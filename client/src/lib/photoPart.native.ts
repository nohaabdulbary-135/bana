import { File } from 'expo-file-system';

/**
 * The chosen photo as a form field on phones. Expo's fetch takes its own File here and throws on React Native's old
 * `{ uri, name, type }` object, so nothing was uploaded.
 */
export const photoPart = async (uri: string): Promise<Blob> => new File(uri);
