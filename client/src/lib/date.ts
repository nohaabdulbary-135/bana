const dateFormat = new Intl.DateTimeFormat('ar-u-ca-gregory-nu-latn', { day: 'numeric', month: 'long', year: 'numeric' });

/** ISO timestamp → "9 ديسمبر 2026" (Gregorian, Western digits like every other number in the app). */
export const formatDate = (iso: string) => dateFormat.format(new Date(iso));
