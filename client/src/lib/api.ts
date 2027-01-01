import { Platform } from 'react-native';

import { recall, recallLastVisit, remember, saveForNextVisit } from './memory';
// Typed client for the bana API (backend/routes/api.php, v1).
export const API_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

export type Currency = { code: string; decimals: number };
export type Brand = { id: number; name: string; slug: string; tagline: string | null; logo_url: string | null };
/** `icon` is a key of the app's own category icons, picked in the admin panel (null = default). */
/** `kind`: the audience (men, women…) is picked first, the glasses type (optical, sun…) after it. */
export type Category = { id: number; name: string; slug: string; icon: string | null; kind: 'audience' | 'type' | 'contact' | 'accessory' };
/** The shelf a product sits on. */
export type ProductKind = 'frame' | 'contact' | 'accessory';
export type Variant = {
  id: number;
  sku: string;
  color_name: string;
  color_hex: string;
  /** Contact lens power; null on frames and accessories. */
  sph: number | null;
  cyl: number | null;
  axis: number | null;
  add: number | null;
  in_stock: boolean;
  image_url: string | null;
  /** The light copy, for lists and the cart. */
  thumb_url: string | null;
  price: number;
  compare_at_price: number | null;
};
export type Badge = 'sale' | 'new' | 'bestseller';
export type Product = {
  id: number;
  kind: ProductKind;
  name: string;
  slug: string;
  brand: { id: number; name: string; slug: string };
  category_slugs: string[];
  image_url: string | null;
  /** The light copy, for lists and the cart. */
  thumb_url: string | null;
  price: number;
  compare_at_price: number | null;
  discount_percent: number | null;
  badges: Badge[];
  in_stock: boolean;
  variants: Variant[];
};
/** Where a tap on the home offer leads; `null` target = display only. */
export type BannerTarget = { type: 'sale' | 'category' | 'brand' | 'product' | 'store'; value: string | null };
export type HomeBanner = { id: number; eyebrow: string | null; title: string; button_label: string | null; image_url: string | null; target: BannerTarget | null };
export type Home = { currency: Currency; /** Missing only while the server is still on the version before several offers. */ banners?: HomeBanner[]; brands: Brand[]; categories: Category[]; kinds: ProductKind[]; new_arrivals: Product[] };

export type FrameShape = 'rectangle' | 'square' | 'round' | 'oval' | 'cat-eye' | 'browline' | 'aviator' | 'geometric';
export const FRAME_SHAPES: FrameShape[] = ['rectangle', 'square', 'round', 'oval', 'cat-eye', 'browline', 'aviator', 'geometric'];
export type ProductDetail = Product & {
  description: string | null;
  shape: string | null;
  material: string | null;
  wear_period: string | null;
  lens_design: string | null;
  pack_size: number | null;
  size: { lens_width: number | null; bridge_width: number | null; temple_length: number | null };
  categories: Category[];
  brand: Brand;
  related: Product[];
};
export type ProductSort = 'new' | 'price_asc' | 'price_desc';
export type ProductQuery = { kind?: ProductKind; category?: string; type?: string; brand?: string; shape?: string; q?: string; on_sale?: '1'; sort?: ProductSort; page?: number; per_page?: number };
export type Page<T> = { data: T[]; meta: { current_page: number; last_page: number; per_page: number; total: number } };

export type LensIcon = 'none' | 'single' | 'progressive' | 'reading' | 'blue';
/** Price band on the worse eye's |SPH| / |CYL|; a null bound is open. */
export type LensPrice = { sph_min: number | null; sph_max: number | null; cyl_min: number | null; cyl_max: number | null; price: number };
export type LensType = {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  requires_prescription: boolean;
  icon: LensIcon | null;
  price_from: number;
  prices: LensPrice[];
};
export type LensAddon = { id: number; name: string; slug: string; description: string | null; group: string; price: number; type_prices: Record<string, number> };
export type LensGroup = { key: string; label: string; multiple: boolean; required: boolean };
export type Lenses = { currency: Currency; types: LensType[]; addons: LensAddon[]; groups: LensGroup[] };
export type EyePower = { sph: number; cyl: number };
/** `total` = lens + add-ons (no frame); lens_price and total are null when the power is outside every band or no prescription was sent. */
/** `type_prices` replaces `price` on particular lens types (keyed by type id). */
export const addonPrice = (addon: LensAddon, typeId: number | undefined) => (typeId === undefined ? undefined : addon.type_prices[typeId]) ?? addon.price;
export type LensQuote = { lens_price: number | null; addons_price: number; total: number | null; price_from: number };

export type Customer = { id: number; phone: string; name: string | null; offers_opt_in: boolean; /** Asked to delete the account; it goes once the open orders finish. */ deletion_pending: boolean };
export type Address = { id: number; label: string | null; city: string; district: string | null; street: string; notes: string | null; is_default: boolean; /** Whether the shop delivers to this city. */ deliverable: boolean };
export type AddressInput = { label?: string; city: string; district?: string; street: string; notes?: string; is_default?: boolean };

export type PaymentMethod = { key: string; name: string; fulfillment: 'delivery' | 'pickup' | null; deposit_percent: number; online: boolean };
export type PickupBranch = { id: number; name: string; city: string | null; address: string | null; working_hours: string | null };
/** `free_from` null: the fee is never waived. No cities: everywhere. */
export type DeliveryRules = { fee: number; free_from: number | null; cities: string[] };
export type CheckoutOptions = { payment_methods: PaymentMethod[]; branches: PickupBranch[]; delivery: DeliveryRules };
/** A branch at checkout; `missing` lists the cart's variant ids it cannot cover. */
export type CheckoutBranch = PickupBranch & { allows_pickup: boolean; missing: number[] };
export type OrderItemInput = {
  variant_id: number;
  quantity: number;
  /** Contact lenses: the eye a box is for, and the prescription a corrective power needs. */
  eye?: 'right' | 'left';
  prescription_id?: number;
  lens?: { type_id: number; addon_ids: number[]; rx?: { mode: 'later' } | { mode: 'manual'; prescription: unknown; consent: true } | { mode: 'saved'; prescription_id: number } };
};
export type OrderInput = { fulfillment: 'delivery' | 'pickup'; address_id?: number; branch_id?: number; payment_method: string; notes?: string; coupon?: string; /** The fee shown to the customer; the server refuses a higher one. */ delivery_fee?: number; items: OrderItemInput[] };
export type CouponQuote = { coupon: string; subtotal: number; discount: number };
export type CartQuote = { subtotal: number; lines: { frame_price: number; lens_price: number; addons_price: number }[] };
export type OrderLine = {
  kind: ProductKind;
  product_name: string; brand_name: string | null; color_name: string; quantity: number; frame_price: number;
  lens_name: string | null; lens_price: number; addons: { name: string; price: number }[]; addons_price: number; is_estimated: boolean; rx_mode: 'none' | 'later' | 'manual' | 'saved';
};
export type Order = {
  number: string; status: string; status_label: string; fulfillment: 'delivery' | 'pickup';
  branch: { name: string; city: string | null; address: string | null };
  address: { label: string | null; city: string; district: string | null; street: string } | null;
  payment_method: string; currency: Currency; subtotal: number; coupon_code: string | null; discount_amount: number; delivery_fee: number; total: number; deposit_percent: number; deposit_amount: number; paid_amount: number; remaining_amount: number;
  /** What can be paid online now, and how the latest online attempt ended. */
  due_now: number; online_payment: 'paid' | 'pending' | 'failed' | null;
  is_estimated: boolean; notes: string | null; can_cancel: boolean; created_at: string; items: OrderLine[];
};

export type Prescription = {
  id: number; label: string | null; status: 'pending' | 'approved' | 'rejected'; status_label: string;
  values: { right: Record<string, number | null>; left: Record<string, number | null>; pd: number | null } | null;
  has_image: boolean; review_notes: string | null; created_at: string;
};
/** `consent`: the customer ticked the agreement to keep it; the server refuses to save without it. */
export type PrescriptionInput = { consent: true; label?: string; right?: Record<string, number | null>; left?: Record<string, number | null>; pd?: number; image?: { uri: string; name: string; type: string } };

export class ApiError extends Error {
  status: number;
  /** Server validation messages by field (e.g. code, phone) and the server's own message; never request data. */
  errors: Record<string, string[]>;
  serverMessage: string | null;
  retryAfter: number | null;
  /** Machine code from the server (e.g. no_account, account_exists). */
  code: string | null;
  constructor(status: number, message: string, details?: { errors?: Record<string, string[]>; message?: string; retryAfter?: number; code?: string }) {
    super(message);
    this.status = status;
    this.errors = details?.errors ?? {};
    this.serverMessage = details?.message ?? null;
    this.retryAfter = details?.retryAfter ?? null;
    this.code = details?.code ?? null;
  }
}

/** Set by lib/auth so every request carries the customer token without this module importing it. */
let tokenProvider: () => string | null = () => null;
export const setTokenProvider = (provider: () => string | null) => {
  tokenProvider = provider;
};

/** Set by lib/auth: called with the token the server just rejected (401), so an expired session signs out. */
let unauthorizedHandler: (token: string) => void = () => undefined;
export const setUnauthorizedHandler = (handler: (token: string) => void) => {
  unauthorizedHandler = handler;
};

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const token = tokenProvider();
  const res = await fetch(`${API_URL}/api/v1${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      // FormData sets its own multipart boundary header.
      ...(init?.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
  });
  if (!res.ok) {
    if (res.status === 401 && token) unauthorizedHandler(token);
    const body = (await res.json().catch(() => null)) as { errors?: Record<string, string[]>; message?: string; retry_after?: number; code?: string } | null;
    // Path only: query strings never carry medical data, and request bodies are never echoed.
    throw new ApiError(res.status, `${init?.method ?? 'GET'} /api/v1${path.split('?')[0]} failed: ${res.status}`, {
      errors: body?.errors,
      message: body?.message,
      retryAfter: body?.retry_after,
      code: body?.code,
    });
  }
  return res.status === 204 ? (undefined as T) : ((await res.json()) as T);
}

export type AuthIntent = 'login' | 'register';
export type OtpChannel = 'sms' | 'whatsapp';
/** The ways a login code can be received now, the main one first. */
export const getOtpChannels = () => request<{ data: OtpChannel[] }>('/auth/otp/channels').then((r) => r.data);
export const sendOtp = (phone: string, intent?: AuthIntent, channel?: OtpChannel) =>
  request<{ data: { expires_in: number; resend_in: number } }>('/auth/otp', { method: 'POST', body: JSON.stringify({ phone, intent, channel }) }).then((r) => r.data);
export const verifyOtp = (phone: string, code: string, name?: string) =>
  request<{ data: { token: string; customer: Customer } }>('/auth/otp/verify', { method: 'POST', body: JSON.stringify({ phone, code, name }) }).then((r) => r.data);
export const getMe = () => request<{ data: Customer }>('/me').then((r) => r.data);
export const updateMe = (name: string) => request<{ data: Customer }>('/me', { method: 'PATCH', body: JSON.stringify({ name }) }).then((r) => r.data);
export const setOffersOptIn = (offers_opt_in: boolean) => request<{ data: Customer }>('/me', { method: 'PATCH', body: JSON.stringify({ offers_opt_in }) }).then((r) => r.data);
export const savePushToken = (token: string, platform: string) => request<void>('/me/push-token', { method: 'POST', body: JSON.stringify({ token, platform }) });
export const deletePushToken = (token: string) => request<void>('/me/push-token', { method: 'DELETE', body: JSON.stringify({ token }) });
export type PageKey = 'about' | 'privacy' | 'terms' | 'returns';
export type PageBlock = { type: 'heading' | 'paragraph'; text: string };
export type PolicyPage = { key: PageKey; title: string; blocks: PageBlock[]; updated_at: string | null };
export const getPage = (key: string) => request<{ data: PolicyPage }>(`/pages/${encodeURIComponent(key)}`).then((r) => r.data);
/** Deletes the signed-in account; `confirm` is the word the customer typed. */
/** The customer when an open order delays the deletion; null when the account is already gone. */
export const deleteAccount = (confirm: string) =>
  request<{ data: Customer } | undefined>('/me', { method: 'DELETE', body: JSON.stringify({ confirm }) }).then((r) => r?.data ?? null);
export const keepAccount = () => request<{ data: Customer }>('/me/deletion-request', { method: 'DELETE' }).then((r) => r.data);
export const logoutRequest = () => request<void>('/auth/logout', { method: 'POST' });
export const getAddresses = () => request<{ data: Address[] }>('/me/addresses').then((r) => r.data);
export const createAddress = (input: AddressInput) => request<{ data: Address }>('/me/addresses', { method: 'POST', body: JSON.stringify(input) }).then((r) => r.data);
export const updateAddress = (id: number, input: AddressInput) => request<{ data: Address }>(`/me/addresses/${id}`, { method: 'PUT', body: JSON.stringify(input) }).then((r) => r.data);
export const deleteAddress = (id: number) => request<void>(`/me/addresses/${id}`, { method: 'DELETE' });

export async function getHome(): Promise<Home> {
  const home = remember('home', (await request<{ data: Home }>('/home')).data);
  saveForNextVisit('home', home);
  return home;
}

/** The last home answer, if any: this visit's, or the previous one's on the web. */
export const knownHome = () => recall<Home>('home') ?? recallLastVisit<Home>('home');
export const knownProduct = (slug: string) => recall<ProductDetail>(`product:${slug}`);

let homeCache: Promise<Home> | null = null;
/** Home payload shared by screens that only need the currency, brands and categories; dropped on failure so a retry refetches. */
export function getCatalogMeta(): Promise<Home> {
  homeCache ??= getHome().catch((e: unknown) => {
    homeCache = null;
    throw e;
  });
  return homeCache;
}

export function getProducts(query: ProductQuery): Promise<Page<Product>> {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== '') params.set(key, String(value));
  }
  return request<Page<Product>>(`/products?${params}`);
}

export async function getProduct(slug: string): Promise<ProductDetail> {
  return remember(`product:${slug}`, (await request<{ data: ProductDetail }>(`/products/${encodeURIComponent(slug)}`)).data);
}

let lensesCache: Promise<Lenses> | null = null;
export function getLenses(): Promise<Lenses> {
  lensesCache ??= request<{ data: Lenses }>('/lenses').then(
    (r) => r.data,
    (e: unknown) => {
      lensesCache = null;
      throw e;
    },
  );
  return lensesCache;
}

/** Server-side price (source of truth). The prescription goes in the body only, never in the URL or logs. */
export async function quoteLens(body: { lens_type_id: number; addon_ids: number[]; prescription?: { right: EyePower; left: EyePower } }): Promise<LensQuote> {
  return (await request<{ data: LensQuote }>('/lenses/quote', { method: 'POST', body: JSON.stringify(body) })).data;
}

export const getCheckoutOptions = () => request<{ data: CheckoutOptions }>('/checkout/options').then((r) => r.data);
export const getAvailability = (items: { variant_id: number; quantity: number }[]) =>
  request<{ data: CheckoutBranch[] }>('/checkout/availability', { method: 'POST', body: JSON.stringify({ items }) }).then((r) => r.data);
export const checkCoupon = (coupon: string, items: OrderItemInput[]) =>
  request<{ data: CouponQuote }>('/checkout/coupon', { method: 'POST', body: JSON.stringify({ coupon, items }) }).then((r) => r.data);
export const quoteCart = (items: OrderItemInput[]) =>
  request<{ data: CartQuote }>('/checkout/coupon', { method: 'POST', body: JSON.stringify({ items }) }).then((r) => r.data);
export const placeOrder = (input: OrderInput) => request<{ data: Order }>('/orders', { method: 'POST', body: JSON.stringify(input) }).then((r) => r.data);
export const getOrders = () => request<{ data: Order[] }>('/orders').then((r) => r.data);
export const getOrder = (number: string) => request<{ data: Order }>(`/orders/${encodeURIComponent(number)}`).then((r) => r.data);
/** `url` is the payment provider's page; null when nothing is due. */
export const startPayment = (number: string, method: string, native: boolean) =>
  request<{ data: { url: string | null } }>(`/orders/${encodeURIComponent(number)}/pay`, { method: 'POST', body: JSON.stringify({ method, native }) }).then((r) => r.data);
export const checkPayment = (number: string) => request<{ data: Order }>(`/orders/${encodeURIComponent(number)}/pay/check`, { method: 'POST' }).then((r) => r.data);
export const cancelOrder = (number: string) => request<{ data: Order }>(`/orders/${encodeURIComponent(number)}/cancel`, { method: 'POST' }).then((r) => r.data);

export const getPrescriptions = () => request<{ data: Prescription[] }>('/me/prescriptions').then((r) => r.data);
export const deletePrescription = (id: number) => request<void>(`/me/prescriptions/${id}`, { method: 'DELETE' });

/** Multipart upload: the photo goes straight to the private disk on the server and is never cached by the app. */
export async function createPrescription(input: PrescriptionInput): Promise<Prescription> {
  const form = new FormData();
  form.append('consent', input.consent ? '1' : '0');
  if (input.label) form.append('label', input.label);
  if (input.right && input.left) {
    for (const [eye, values] of [['right', input.right], ['left', input.left]] as const) {
      for (const [key, value] of Object.entries(values)) if (value !== null && value !== undefined) form.append(`${eye}[${key}]`, String(value));
    }
    if (input.pd !== undefined) form.append('pd', String(input.pd));
  }
  if (input.image) {
    // Native takes a {uri,name,type} descriptor; the web needs a real Blob.
    form.append('image', Platform.OS === 'web' ? await (await fetch(input.image.uri)).blob() : (input.image as unknown as Blob), input.image.name);
  }
  return (await request<{ data: Prescription }>('/me/prescriptions', { method: 'POST', body: form })).data;
}

export type AppNotification = { id: string; title: string; body: string; data: { type?: 'order' | 'prescription' | 'chat' | 'offers' | 'general'; number?: string; id?: number; topic?: string; staff?: number }; read: boolean; created_at: string };
export const getNotifications = () => request<{ data: AppNotification[]; meta: { unread: number } }>('/me/notifications');
/** Badge count only: `per_page=0` returns no rows, just `meta.unread`. */
export const getUnreadCount = () => request<{ meta: { unread: number } }>('/me/notifications?per_page=0').then((r) => r.meta.unread);
export const markNotificationsRead =(id?: string) => request<void>(id ? `/me/notifications/${id}/read` : '/me/notifications/read', { method: 'POST' });

export type ChatMessage = { id: number; from: 'customer' | 'staff'; body: string | null; has_image: boolean; read: boolean; created_at: string };
/** Which thread: the technician's or the doctor's. */
export type ChatTopic = 'technician' | 'doctor';
export type ChatStaff = { id: number; name: string; branch: string | null };
export const getChatStaff = async (topic: ChatTopic) => (await request<{ data: ChatStaff[] }>(`/me/chat/staff?with=${topic}`)).data;
/** `staff` = the chosen person's id, or 0 for the thread with whoever is available. */
export const getChat = (topic: ChatTopic, staff: number, after?: number) =>
  request<{ data: ChatMessage[]; meta: { assignee: string | null } }>(`/me/chat?with=${topic}${staff ? `&staff=${staff}` : ''}${after ? `&after=${after}` : ''}`);

export const getFavorites = () => request<{ data: Product[] }>('/me/favorites').then((r) => r.data);
export const addFavorite = (productId: number) => request<void>(`/me/favorites/${productId}`, { method: 'PUT' });
export const removeFavorite = (productId: number) => request<void>(`/me/favorites/${productId}`, { method: 'DELETE' });
export const chatImageUrl = (id: number) => `${API_URL}/api/v1/me/chat/messages/${id}/image`;

/** Text and/or a photo; the photo goes to the private disk and is fetched back with the customer's token. */
export async function sendChatMessage(input: { topic: ChatTopic; staff: number; body?: string; image?: { uri: string; name: string; type: string } }): Promise<ChatMessage> {
  const form = new FormData();
  form.append('with', input.topic);
  if (input.staff) form.append('staff', String(input.staff));
  if (input.body) form.append('body', input.body);
  if (input.image) form.append('image', Platform.OS === 'web' ? await (await fetch(input.image.uri)).blob() : (input.image as unknown as Blob), input.image.name);
  return (await request<{ data: ChatMessage }>('/me/chat/messages', { method: 'POST', body: form })).data;
}
