// Arabic strings (default language). Keys are grouped by screen.
// Voice: warm, friendly Yemeni Sana'ani dialect (not formal MSA) — see AGENTS.md / memory.
export default {
  common: {
    soon: 'قريب إن شاء الله',
    soonHint: 'بنجهّزها لك ذلحين، ارجع لنا بعد شوية.',
    retry: 'جرّب مرة ثانية',
    loadError: 'مافيش اتصال ذلحين، شيّك على النت وجرّب مرة ثانية.',
    viewAll: 'شوف الكل',
  },
  animations: {
    loading: 'لحظة، بنجهّز لك',
  },
  badges: {
    sale: 'خصم {{percent}}%',
    new: 'جديد',
    bestseller: 'عليه طلب',
  },
  tabs: {
    home: 'الرئيسية',
    store: 'المتجر',
    cart: 'السلة',
    orders: 'طلباتي',
    account: 'حسابي',
  },
  home: {
    logoLabel: 'شعار bana',
    wordmark: 'BANA',
    notifications: 'الإشعارات',
    greeting: 'حيّاك الله',
    titles: [
      'عيونك تستاهل أحلى إطار',
      'معك وصفة؟ ارفعها وارتاح',
      'شوف جديدنا اليوم',
      'إطارك يوصل لباب بيتك',
    ],
    searchPlaceholder: 'دوّر على إطار، ماركة، أو عدسة',
    heroEyebrow: 'عرض الشتاء',
    heroTitle: 'خصم 20% على العدسات المضادة للانعكاس',
    heroCta: 'تسوّق ذلحين',
    uploadPrescription: 'ارفع وصفتك',
    talkToTechnician: 'كلّم الفنّي',
    trackOrder: 'تابع طلبك',
    brands: 'ماركاتنا',
    allCategories: 'الكل',
    newArrivals: 'وصل جديد',
    empty: 'مافيش منتجات هنا ذلحين.',
    favorite: 'ضيفه للمفضلة',
  },
  // Guided assistant (scripted, not AI) — friendly Sana'ani voice.
  bot: {
    name: 'بانا',
    role: 'مساعدك في bana',
    a11yOpen: 'افتح المساعد بانا',
    close: 'اقفل',
    dismiss: 'خلاص، شكرًا',
    greeting: 'يا مرحبا! أنا بانا، حيّاك الله.',
    ask: 'ايش تشتي نسوي ذلحين؟',
    note: 'أنا مساعد يوجّهك بس، ومش بديل عن الفحص عند الدكتور.',
    prompts: {
      prescription: 'ارفع وصفتك وأنا أجهّزها لك',
      track: 'خلّني أتابع لك طلبك',
      browse: 'محتار في الإطار؟ خلّني أوريك الجديد',
      technician: 'عندك سؤال؟ فنّي البصريات موجود',
    },
    chips: {
      prescription: 'ارفع وصفتك',
      track: 'تتبع طلبي',
      technician: 'تحدث مع فني',
      browse: 'تصفح الإطارات',
    },
    replies: {
      prescription: 'تمام، خلّنا نبدأ بوصفتك.',
      track: 'قده، بوريك طلبك ذلحين.',
      technician: 'حاضر، بوصّلك بفنّي البصريات.',
      browse: 'يلا، شوف الجديد عندنا.',
    },
  },
};
