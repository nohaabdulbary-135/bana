import { createInstance } from 'i18next';
import { initReactI18next } from 'react-i18next';

import ar from './ar';

const i18n = createInstance();

// shortcut: Arabic only in the MVP (SRS §7); detect the device language via expo-localization when English is added.
i18n.use(initReactI18next).init({
  lng: 'ar',
  fallbackLng: 'ar',
  resources: { ar: { translation: ar } },
  interpolation: { escapeValue: false },
});

export default i18n;
