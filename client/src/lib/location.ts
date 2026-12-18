import * as Location from 'expo-location';

export type Point = { latitude: number; longitude: number };

/** The device's position, or null when refused or unavailable. Used on the device only, never sent to the server. */
export async function currentPoint(): Promise<Point | null> {
  try {
    const { granted } = await Location.requestForegroundPermissionsAsync();
    if (!granted) return null;
    const timeout = new Promise<null>((resolve) => setTimeout(() => resolve(null), 10000));
    const position = await Promise.race([Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced }), timeout]);
    return position ? position.coords : null;
  } catch {
    return null;
  }
}

/** Straight-line distance in kilometres. */
export function distanceKm(a: Point, b: Point): number {
  const rad = Math.PI / 180;
  const h = Math.sin(((b.latitude - a.latitude) * rad) / 2) ** 2 + Math.cos(a.latitude * rad) * Math.cos(b.latitude * rad) * Math.sin(((b.longitude - a.longitude) * rad) / 2) ** 2;
  return 12742 * Math.asin(Math.sqrt(h));
}
