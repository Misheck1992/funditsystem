/**
 * Photos and files for a lead, kept in the app's private folder until the
 * server has them. Photos are shrunk to at most 1600 px wide JPEG, and
 * compressed harder until they fit the server's upload limit.
 */
import { File } from "expo-file-system";
import { ImageManipulator, SaveFormat } from "expo-image-manipulator";
import { docsDir } from "./files";
import { COMPRESS_TRIES } from "./forms";
import { newRef } from "./store";

export class TooLarge extends Error {}

function folder() {
  const dir = docsDir();
  if (!dir.exists) dir.create({ intermediates: true, idempotent: true });
  return dir;
}

async function keep(source: File, ext: string): Promise<{ uri: string; bytes: number }> {
  const target = new File(folder(), `${newRef()}.${ext}`);
  await source.copy(target);
  return { uri: target.uri, bytes: target.size };
}

/** The camera's original or the picker's copy sits in the cache: it goes once the kept copy exists. */
function discard(uri: string) {
  try {
    new File(uri).delete();
  } catch {
    /* already gone, or not ours to delete */
  }
}

/** A camera or gallery image: resized and compressed until it is under maxKb. */
export async function storeImage(uri: string, width: number | undefined, maxKb: number): Promise<{ uri: string; bytes: number }> {
  for (const t of COMPRESS_TRIES) {
    const ctx = ImageManipulator.manipulate(uri);
    if (!width || width > t.width) ctx.resize({ width: t.width });
    const image = await ctx.renderAsync();
    const out = await image.saveAsync({ compress: t.compress, format: SaveFormat.JPEG });
    const file = new File(out.uri);
    if (file.size <= maxKb * 1024) {
      const kept = await keep(file, "jpg");
      file.delete();
      discard(uri);
      return kept;
    }
    file.delete();
  }
  throw new TooLarge(`The photo is still larger than ${maxKb} KB after compressing. Take it again closer up.`);
}

/** A chosen PDF or PNG, kept as it is if it fits. */
export async function storeFile(uri: string, mime: string, maxKb: number): Promise<{ uri: string; bytes: number }> {
  const file = new File(uri);
  if (file.size > maxKb * 1024) throw new TooLarge(`The file is larger than ${maxKb} KB.`);
  const kept = await keep(file, mime === "application/pdf" ? "pdf" : "png");
  discard(uri);
  return kept;
}

/** The signature pad's drawing (base64 PNG). */
export async function storePng(base64: string): Promise<{ uri: string; bytes: number }> {
  const target = new File(folder(), `${newRef()}.png`);
  target.create();
  await target.write(base64, { encoding: "base64" });
  return { uri: target.uri, bytes: target.size };
}
