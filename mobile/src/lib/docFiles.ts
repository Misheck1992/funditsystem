/**
 * Seeing a document that is attached to a lead. A file stays on the tablet only until it reaches
 * the server (sync.ts deletes it then), so a sent document is fetched back from the server once
 * and kept in the cache.
 */
import { Directory, File, Paths } from "expo-file-system";
import { getToken } from "./api";
import { API_URL } from "./config";

type Doc = { uri: string | null; file_name: string | null; server_id: number | null };

const extension = (d: Doc) => (d.uri ?? d.file_name ?? "").split("?")[0].split(".").pop()?.toLowerCase() ?? "";

/** How the document is shown: a picture in the app, or a PDF handed to the tablet's viewer. */
export function docKind(d: Doc): "image" | "pdf" {
  return extension(d) === "pdf" ? "pdf" : "image";
}

/** The cached copy of a sent document. */
export function docCacheName(d: Doc): string {
  const ext = extension(d);
  return `doc-${d.server_id}.${ext === "pdf" || ext === "png" ? ext : "jpg"}`;
}

const cacheDir = () => new Directory(Paths.cache, "documents");

/** The file already on the tablet, if any (the original, or a copy fetched earlier). */
export function localDocFile(d: Doc): File | null {
  if (d.uri) {
    const f = new File(d.uri);
    if (f.exists) return f;
  }
  if (d.server_id) {
    const f = new File(cacheDir(), docCacheName(d));
    if (f.exists) return f;
  }
  return null;
}

/** The document's file, fetched from the server when the tablet no longer has it. */
export async function docFile(d: Doc): Promise<File> {
  const local = localDocFile(d);
  if (local) return local;
  if (!d.server_id) throw new Error("This document is no longer on the tablet.");
  const dir = cacheDir();
  if (!dir.exists) dir.create({ intermediates: true });
  const target = new File(dir, docCacheName(d));
  const token = await getToken();
  try {
    return await File.downloadFileAsync(`${API_URL}/document/${d.server_id}`, target, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
      idempotent: true,
    });
  } catch {
    if (target.exists) target.delete();
    throw new Error("The document could not be fetched from Fundit. Check the signal and try again.");
  }
}
