import { useEffect, useState } from 'react';

import { FONT_FAMILY } from '@/components/Text';

// public/index.html declares the web fonts (light WOFF2 copies) and starts them alongside the app's code, so they
// are normally here already. On a slow line the app shows at once instead, and the text changes when they arrive.
const MAX_WAIT_MS = 500;

/** True once the brand font is loaded, or after a short wait. */
export function useBrandFont(): boolean {
  const [ready, setReady] = useState(false);

  useEffect(() => {
    const done = () => setReady(true);
    const timer = setTimeout(done, MAX_WAIT_MS);
    Promise.all(Object.values(FONT_FAMILY).map((family) => document.fonts.load(`16px ${family}`, 'aأ'))).then(done, done);
    return () => clearTimeout(timer);
  }, []);

  return ready;
}
