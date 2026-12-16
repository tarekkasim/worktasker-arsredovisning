#!/usr/bin/env python3
"""Bounded, offline cryptographic checks of TellusTalk PDF envelopes.
This verifies CMS signatures and RFC3161 message imprints, not signer trust.
"""
import hashlib
import hmac
import io
import json
import os
import re
import resource
import subprocess
import sys
import tempfile
from pathlib import Path
from pypdf import PdfReader

MAX = 30 * 1024 * 1024
OPENSSL = '/usr/bin/openssl'
SHA_OIDS = {bytes.fromhex('608648016503040201'): 'sha256',
            bytes.fromhex('608648016503040202'): 'sha384',
            bytes.fromhex('608648016503040203'): 'sha512'}


def tlv(data, offset=0):
    if offset + 2 > len(data):
        raise ValueError('der')
    tag, count = data[offset:offset+2]
    pos = offset + 2
    if count & 128:
        n = count & 127
        if not 1 <= n <= 4 or pos+n > len(data) or data[pos] == 0:
            raise ValueError('der')
        count = int.from_bytes(data[pos:pos+n], 'big')
        pos += n
        if count < 128:
            raise ValueError('der')
    end = pos+count
    if end > len(data):
        raise ValueError('der')
    return tag, data[pos:end], end


def require_tlv(data, offset, expected):
    tag, value, end = tlv(data, offset)
    if tag != expected:
        raise ValueError('der')
    return value, end


def timestamp_imprint(tst, payload):
    info, end = require_tlv(tst, 0, 0x30)
    if end != len(tst):
        return False
    version, pos = require_tlv(info, 0, 0x02)
    if version != b'\x01':
        return False
    _, pos = require_tlv(info, pos, 0x06)
    imprint, _ = require_tlv(info, pos, 0x30)
    alg, pos = require_tlv(imprint, 0, 0x30)
    oid, p = require_tlv(alg, 0, 0x06)
    if alg[p:] not in (b'', b'\x05\x00'):
        return False
    digest, end = require_tlv(imprint, pos, 0x04)
    name = SHA_OIDS.get(oid)
    return bool(name and end == len(imprint) and hmac.compare_digest(digest, hashlib.new(name, payload).digest()))


def parse_fields(data):
    reader = PdfReader(io.BytesIO(data), strict=True)
    if reader.is_encrypted:
        raise ValueError('encrypted')
    fields = reader.get_fields() or {}
    if len(fields) > 200:
        raise ValueError('fields')
    values = []
    for field in fields.values():
        if field.get('/FT') == '/Sig' and field.get('/V'):
            value = field['/V'].get_object()
            if value.get('/SubFilter') not in ('/ETSI.CAdES.detached', '/adbe.pkcs7.detached', '/ETSI.RFC3161'):
                raise ValueError('unsupported signature')
            br = value.get('/ByteRange')
            if not br or len(br) != 4 or not all(isinstance(n, int) for n in br):
                raise ValueError('range')
            start, a, b, count = map(int, br)
            if start != 0 or not 0 < a < b < b+count <= len(data) or b-a > 1024*1024:
                raise ValueError('range')
            contents = bytes(value['/Contents'])
            gap = data[a:b]
            if not re.fullmatch(rb'<[0-9a-fA-F\s]+>', gap) or bytes.fromhex(gap[1:-1].decode('ascii')) != contents:
                raise ValueError('signature gap')
            _, _, end = tlv(contents)
            if contents[0] != 0x30 or any(contents[end:]):
                raise ValueError('cms padding')
            rev = b+count
            if not data[:rev].rstrip().endswith(b'%%EOF'):
                raise ValueError('revision')
            values.append((str(value['/SubFilter']), rev, contents[:end], data[:a]+data[b:rev], (a,b,count)))
    if len(values) > 12:
        raise ValueError('signatures')
    return values, reader


def verify_cms(kind, cms, payload, directory):
    sig = directory/'signature.der'; sig.write_bytes(cms)
    body = directory/'signed.bin'; body.write_bytes(payload)
    out = directory/'cms-content.bin'
    command = [OPENSSL, 'cms', '-verify', '-binary', '-inform', 'DER', '-in', str(sig), '-noverify', '-out', str(out)]
    if kind != '/ETSI.RFC3161':
        command += ['-content', str(body)]
    result = subprocess.run(command, stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=8)
    if result.returncode:
        return False
    if kind == '/ETSI.RFC3161':
        return timestamp_imprint(out.read_bytes(), payload)
    return True


def signed_evidence(reader, original_hash):
    # Read attachments from the actual CMS-covered revision, never just the latest revision.
    attachments = reader.attachments
    names = list(attachments)
    if len(names) != 2 or 'signatures.json' not in names:
        return False, 0
    pdf_name = next((name for name in names if name.lower().endswith('.pdf')), None)
    if not pdf_name:
        return False, 0
    originals, evidences = attachments[pdf_name], attachments['signatures.json']
    if len(originals) != 1 or len(evidences) != 1 or len(originals[0]) > 10*1024*1024 or len(evidences[0]) > 2*1024*1024:
        return False, 0
    actual = hashlib.sha256(originals[0]).hexdigest()
    if not hmac.compare_digest(actual, original_hash):
        return False, 0
    evidence = json.loads(evidences[0])
    if not isinstance(evidence, list) or not 1 <= len(evidence) <= 100:
        return True, 0
    count = 0
    ids = set()
    for e in evidence:
        if not isinstance(e, dict) or not isinstance(e.get('signature_data'), str) or not e['signature_data']:
            return True, 0
        files = e.get('signed_files')
        if not isinstance(files, list) or len(files) != 1 or not isinstance(files[0], dict) or files[0].get('sha256') != actual or files[0].get('size') not in (len(originals[0]), 4*((len(originals[0])+2)//3)):
            return True, 0
        ident = e.get('personal_id')
        if not isinstance(ident, str) or not ident or ident in ids:
            return True, 0
        ids.add(ident); count += 1
    # Count is only evidence records in the CMS revision, NOT verified BankID identities.
    return True, count


def check(data, expected_hash):
    result = {'status':'not_validated','cms_integrity':False,'original_match':False,'timestamp_integrity':False,'full_byte_coverage':False,'evidence_records':0,'trust':'not_checked','bankid_identities':'not_checked'}
    if len(data) > MAX or not data.startswith(b'%PDF-') or not data.rstrip().endswith(b'%%EOF') or not re.fullmatch(r'[a-f0-9]{64}', expected_hash):
        return result
    values, reader = parse_fields(data)
    if not values:
        return result
    with tempfile.TemporaryDirectory(prefix='wt-pdf-') as tmp:
        folder = Path(tmp)
        verified = []
        for kind, revision, cms, payload, bounds in sorted(values, key=lambda v:v[1]):
            if not verify_cms(kind, cms, payload, folder):
                return result
            # Confirm the signature field exists in the exact signed revision, not just in later edits.
            rev_values, rev_reader = parse_fields(data[:revision])
            if not any(k == kind and end == revision and sig == cms and br == bounds for k,end,sig,_,br in rev_values):
                return result
            verified.append((kind, revision, rev_reader))
        cms_revisions = [v for v in verified if v[0] != '/ETSI.RFC3161']
        if not cms_revisions:
            return result
        _, signed_end, signed_reader = cms_revisions[-1]
        result['cms_integrity'] = True
        result['original_match'], result['evidence_records'] = signed_evidence(signed_reader, expected_hash)
        result['full_byte_coverage'] = verified[-1][1] == len(data)
        result['timestamp_integrity'] = any(k == '/ETSI.RFC3161' and end == len(data) and end >= signed_end for k,end,_ in verified)
        # A valid timestamp alone does not establish that later semantic PDF revisions are authorised.
        # A self-issued certificate can also have a valid CMS. Never declare a document legally verified here.
        result['status'] = 'integrity_checked'
        return result


def main():
    resource.setrlimit(resource.RLIMIT_CPU, (35,35))
    resource.setrlimit(resource.RLIMIT_AS, (768*1024*1024,768*1024*1024))
    resource.setrlimit(resource.RLIMIT_FSIZE, (64*1024*1024,64*1024*1024))
    os.umask(0o077)
    try:
        path = Path(sys.argv[1]); expected = sys.argv[2]
        if path.stat().st_size > MAX:
            raise ValueError('size')
        print(json.dumps(check(path.read_bytes(), expected), separators=(',',':')))
    except Exception:
        # Never disclose PDF content, signer information or internal paths to browsers/logs.
        print(json.dumps({'status':'not_validated','trust':'not_checked','bankid_identities':'not_checked'}))

if __name__ == '__main__':
    main()
