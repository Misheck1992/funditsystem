/** Where photos and documents wait on the tablet until the server has them (app-private storage). */
import { Directory, Paths } from "expo-file-system";

export const docsDir = () => new Directory(Paths.document, "field-docs");
