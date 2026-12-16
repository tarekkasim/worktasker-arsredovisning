"""Synthetic self-issued CMS: integrity is not trust. No customer data."""
import hashlib
import json
import re
import subprocess
import tempfile
import unittest
from pathlib import Path
from pypdf import PdfWriter
from pypdf.generic import DictionaryObject, NameObject, ArrayObject, NumberObject, ByteStringObject, TextStringObject
from verify import check

class VerificationTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.TemporaryDirectory()
        d = Path(cls.tmp.name)
        original = d/'original.pdf'
        writer = PdfWriter(); writer.add_blank_page(100, 100); writer.write(original)
        cls.original = original.read_bytes(); cls.sha = hashlib.sha256(cls.original).hexdigest()
        writer = PdfWriter(); writer.add_blank_page(100, 100)
        writer.add_attachment('original.pdf', cls.original)
        writer.add_attachment('signatures.json', json.dumps([{'personal_id':'synthetic','signature_data':'synthetic-evidence-not-bankid','signed_files':[{'sha256':cls.sha,'size':len(cls.original)}]}]).encode())
        sig = DictionaryObject({NameObject('/Type'):NameObject('/Sig'),NameObject('/Filter'):NameObject('/Adobe.PPKLite'),NameObject('/SubFilter'):NameObject('/ETSI.CAdES.detached'),NameObject('/ByteRange'):ArrayObject([NumberObject(x) for x in [0,1111111111,2222222222,3333333333]]),NameObject('/Contents'):ByteStringObject(b'\x00'*8192)})
        field = DictionaryObject({NameObject('/FT'):NameObject('/Sig'),NameObject('/T'):TextStringObject('Synthetic'),NameObject('/V'):writer._add_object(sig)})
        writer._root_object[NameObject('/AcroForm')] = writer._add_object(DictionaryObject({NameObject('/Fields'):ArrayObject([writer._add_object(field)])}))
        unsigned = d/'envelope.pdf'; writer.write(unsigned)
        pdf = unsigned.read_bytes()
        match=re.search(rb'<0{16384}>',pdf); assert match
        a,b=match.span(); pdf=pdf.replace(b'1111111111',f'{a:010d}'.encode()).replace(b'2222222222',f'{b:010d}'.encode()).replace(b'3333333333',f'{len(pdf)-b:010d}'.encode())
        payload=d/'payload'; payload.write_bytes(pdf[:a]+pdf[b:]); key=d/'key'; cert=d/'cert'; cms=d/'cms'
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-subj','/CN=Synthetic test only','-keyout',str(key),'-out',str(cert),'-days','1'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        subprocess.run(['openssl','cms','-sign','-binary','-in',str(payload),'-signer',str(cert),'-inkey',str(key),'-outform','DER','-out',str(cms)],check=True)
        hexsig=cms.read_bytes().hex().encode(); assert len(hexsig)<16384
        cls.signed=pdf[:a]+b'<'+hexsig.ljust(16384,b'0')+b'>'+pdf[b:]
    @classmethod
    def tearDownClass(cls): cls.tmp.cleanup()
    def test_self_signed_is_integrity_not_trust(self):
        r=check(self.signed,self.sha); self.assertTrue(r['cms_integrity']); self.assertTrue(r['original_match']); self.assertEqual(r['evidence_records'],1); self.assertEqual(r['trust'],'not_checked'); self.assertEqual(r['bankid_identities'],'not_checked')
    def test_wrong_original(self): self.assertFalse(check(self.signed,'0'*64)['original_match'])
    def test_unsigned(self): self.assertFalse(check(self.original,self.sha)['cms_integrity'])
    def test_tampered(self):
        corrupt=self.signed.replace(b'Synthetic',b'Xynthetic',1)
        self.assertFalse(check(corrupt,self.sha)['cms_integrity'])

if __name__=='__main__': unittest.main()
