import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';

export type PickedPhoto = { uri: string; name: string; type: string };

/** Longest side sent, in pixels: small print on a prescription stays readable. */
const MAX_SIDE = 2400;

/**
 * Lets the customer choose one photo and returns it ready to upload; null when they chose nothing.
 * Always a JPG: iPhone camera photos are HEIC, which the server and most browsers staff use cannot read, and a full-size
 * photo can pass the server's limit. Saving it anew also drops what the camera hid in the file, such as the place.
 */
export async function pickPhoto(): Promise<PickedPhoto | null> {
  // Full quality here, as the photo is compressed once below.
  const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
  const asset = res.canceled ? null : res.assets[0];
  if (!asset) return null;
  try {
    const photo = ImageManipulator.manipulate(asset.uri);
    if (Math.max(asset.width, asset.height) > MAX_SIDE) photo.resize(asset.width >= asset.height ? { width: MAX_SIDE } : { height: MAX_SIDE });
    const { uri } = await (await photo.renderAsync()).saveAsync({ format: SaveFormat.JPEG, compress: 0.85 });
    return { uri, name: 'photo.jpg', type: 'image/jpeg' };
  } catch {
    // Could not be read here: send it as it is, and the server says whether it accepts it.
    return { uri: asset.uri, name: asset.fileName ?? 'photo.jpg', type: asset.mimeType ?? 'image/jpeg' };
  }
}
