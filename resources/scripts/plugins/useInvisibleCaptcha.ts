import { useCallback, useEffect, useRef } from 'react';
import Reaptcha from 'reaptcha';

export const CAPTCHA_FAILED =
    'Sikkerhedstjekket (reCAPTCHA) blev ikke gennemført. Prøv igen. Bruger du en annonceblokering, Brave Shields eller ' +
    '"Undgå sporing på tværs af websteder" på iPhone, så slå det fra for denne side.';

/**
 * Invisible reCAPTCHA as a promise: `await getToken()` before a request.
 *
 * The old pattern (store the token in state, then submit the form again from
 * onVerify) ran the check twice, because the second submit still saw the old,
 * empty token. On some phones the second check never finished, so the button
 * hung on "Logger ind…". This resolves with the token directly, gives up with
 * a message after a while or on a reCAPTCHA error, and resets the widget after
 * each use so the next try gets a fresh token.
 */
export default function useInvisibleCaptcha(enabled: boolean, timeoutMs = 90000) {
    const ref = useRef<Reaptcha>(null);
    const pending = useRef<{ resolve: (t: string) => void; reject: (e: Error) => void; timer: number } | null>(null);

    const settle = (fn: (p: NonNullable<typeof pending.current>) => void) => {
        const p = pending.current;
        if (!p) return;
        pending.current = null;
        window.clearTimeout(p.timer);
        fn(p);
    };

    const fail = useCallback(() => {
        settle((p) => p.reject(new Error(CAPTCHA_FAILED)));
        try {
            ref.current?.reset();
        } catch {
            // Not rendered.
        }
    }, []);

    useEffect(() => () => fail(), []);

    const getToken = useCallback((): Promise<string> => {
        if (!enabled) return Promise.resolve('');
        fail();

        return new Promise<string>((resolve, reject) => {
            const timer = window.setTimeout(fail, timeoutMs);
            pending.current = { resolve, reject, timer };
            if (!ref.current) {
                fail();
                return;
            }
            ref.current.execute().catch(() => fail());
        });
    }, [enabled, timeoutMs]);

    const onVerify = useCallback((token: string) => {
        settle((p) => p.resolve(token));
        // A token works once; the next attempt needs a new check.
        window.setTimeout(() => {
            try {
                ref.current?.reset();
            } catch {
                // Not rendered.
            }
        }, 0);
    }, []);

    return {
        getToken,
        captchaProps: { ref, size: 'invisible' as const, onVerify, onExpire: fail, onError: fail },
    };
}
