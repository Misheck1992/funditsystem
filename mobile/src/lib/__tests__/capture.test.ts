const mockDeleted: string[] = [];
jest.mock("expo-file-system", () => {
  class File {
    uri: string;
    constructor(a: any, b?: string) {
      this.uri = b ? `${a.uri ?? a}/${b}` : String(a);
    }
    get size() {
      return 1000;
    }
    async copy() {}
    delete() {
      mockDeleted.push(this.uri);
    }
  }
  return {
    File,
    Paths: { document: "file:///doc" },
    Directory: jest.fn().mockImplementation(() => ({ uri: "file:///doc/field-docs", exists: true, create: jest.fn() })),
  };
});
jest.mock("expo-image-manipulator", () => ({
  SaveFormat: { JPEG: "jpeg" },
  ImageManipulator: {
    manipulate: () => ({ resize: jest.fn(), renderAsync: async () => ({ saveAsync: async () => ({ uri: "file:///cache/manipulated.jpg" }) }) }),
  },
}));
jest.mock("../store", () => ({ newRef: () => "ref1" }));

import { storeFile, storeImage } from "../capture";

beforeEach(() => (mockDeleted.length = 0));

it("a camera photo's original is deleted from the cache once the compressed copy is kept", async () => {
  await storeImage("file:///cache/Camera/original.jpg", 4000, 5120);
  expect(mockDeleted).toEqual(expect.arrayContaining(["file:///cache/manipulated.jpg", "file:///cache/Camera/original.jpg"]));
});

it("a picked file's cache copy is deleted once it is kept", async () => {
  await storeFile("file:///cache/DocumentPicker/payslip.pdf", "application/pdf", 5120);
  expect(mockDeleted).toContain("file:///cache/DocumentPicker/payslip.pdf");
});
