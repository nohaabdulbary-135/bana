// Phone push lives in push.native.ts; browsers get the in-app inbox only.

/** Ask (or, with `ask: false`, only reuse) the permission and tell the server about this device. */
export async function registerPush(_ask: boolean): Promise<'ok' | 'denied' | 'unavailable'> {
  return 'unavailable';
}

export async function unregisterPush(): Promise<void> {}

/** Opens what a tapped phone notification points to. */
export function usePushTaps(_ready: boolean): void {}
