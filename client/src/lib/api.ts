// Typed client for the bana API (backend/routes/api.php, v1).
const API_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

export type Currency = { code: string; decimals: number };
export type Brand = { id: number; name: string; slug: string; tagline: string | null; logo_url: string | null };
/** `icon` is a key of the app's own category icons, picked in the admin panel (null = default). */
export type Category = { id: number; name: string; slug: string; icon: string | null };
export type Variant = {
  id: number;
  sku: string;
  color_name: string;
  color_hex: string;
  image_url: string | null;
  price: number;
  compare_at_price: number | null;
};
export type Badge = 'sale' | 'new' | 'bestseller';
export type Product = {
  id: number;
  name: string;
  slug: string;
  brand: { id: number; name: string; slug: string };
  category_slugs: string[];
  image_url: string | null;
  price: number;
  compare_at_price: number | null;
  discount_percent: number | null;
  badges: Badge[];
  variants: Variant[];
};
export type Home = { currency: Currency; brands: Brand[]; categories: Category[]; new_arrivals: Product[] };

export async function getHome(): Promise<Home> {
  const res = await fetch(`${API_URL}/api/v1/home`, { headers: { Accept: 'application/json' } });
  if (!res.ok) {
    throw new Error(`GET /api/v1/home failed: ${res.status}`);
  }
  return ((await res.json()) as { data: Home }).data;
}
