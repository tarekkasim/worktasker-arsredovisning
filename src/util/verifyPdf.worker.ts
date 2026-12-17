import { verifyBrowserPdf, type IntegrityResult } from "./verifyBrowserPdf.ts";
const worker = self as unknown as {
  onmessage: ((event: MessageEvent<{ buffer: ArrayBuffer; originalHash: string }>) => void) | null;
  postMessage: (result: IntegrityResult) => void;
};
worker.onmessage = async (event) => {
  const {buffer, originalHash} = event.data;
  worker.postMessage(await verifyBrowserPdf(buffer, originalHash));
};
