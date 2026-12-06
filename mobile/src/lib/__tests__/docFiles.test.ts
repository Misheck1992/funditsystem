import { docKind, docCacheName } from "../docFiles";

const doc = (over: Partial<{ uri: string | null; file_name: string | null; server_id: number | null }>) => ({
  uri: null,
  file_name: null,
  server_id: null,
  ...over,
});

describe("docKind", () => {
  it("knows a PDF by the tablet file or the server's file name", () => {
    expect(docKind(doc({ uri: "file:///data/docs/abc.pdf" }))).toBe("pdf");
    expect(docKind(doc({ file_name: "Statement.PDF", server_id: 4 }))).toBe("pdf");
  });
  it("treats photos, signatures and unknown names as images", () => {
    expect(docKind(doc({ uri: "file:///data/docs/abc.jpg" }))).toBe("image");
    expect(docKind(doc({ file_name: "sig.png", server_id: 4 }))).toBe("image");
    expect(docKind(doc({ server_id: 4 }))).toBe("image");
  });
});

describe("docCacheName", () => {
  it("names the downloaded copy by server id with the right extension", () => {
    expect(docCacheName(doc({ server_id: 12, file_name: "a.pdf" }))).toBe("doc-12.pdf");
    expect(docCacheName(doc({ server_id: 12, file_name: "a.png" }))).toBe("doc-12.png");
    expect(docCacheName(doc({ server_id: 12 }))).toBe("doc-12.jpg");
  });
});
