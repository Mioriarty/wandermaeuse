import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { SharedProps } from '@/types';

/**
 * Says whether something was saved and if not, why, for every form in the
 * admin: rejected fields, a refusal by the server, and requests that never got
 * a proper answer. An error replaces the last success message and sticks to the top edge, because the button that was pressed is
 * often far below the start of the page.
 */
export default function SaveNotice() {
    const { flash, errors } = usePage<SharedProps>().props;
    const [failure, setFailure] = useState<string | null>(null);

    useEffect(() => {
        const listeners = [
            router.on('start', () => setFailure(null)),
            router.on('httpException', (event) => {
                setFailure(describeStatus(event.detail.response.status));
                // Locally Inertia's overlay with the stack trace is worth keeping.
                if (import.meta.env.PROD) event.preventDefault();
            }),
            router.on('networkError', (event) => {
                setFailure('Keine Verbindung zum Server. Es wurde nichts gespeichert – versuch es gleich noch einmal.');
                event.preventDefault();
            }),
        ];
        return () => listeners.forEach((off) => off());
    }, []);

    const rejected = [...new Set(Object.values(errors ?? {}).flat())];
    const messages = failure ? [failure] : [...(flash?.error ? [flash.error] : []), ...rejected];
    if (messages.length === 0) {
        return flash?.success ? (
            <p role="status" className="border-b border-ink bg-ink px-6 py-2 text-sm text-paper">
                {flash.success}
            </p>
        ) : null;
    }

    return (
        <div role="alert" className="sticky top-0 z-30 border-b border-error bg-error px-6 py-3 text-sm text-paper">
            {!failure && rejected.length > 0 && <p className="font-medium">Das hat nicht geklappt:</p>}
            {messages.map((message) => (
                <p key={message}>{message}</p>
            ))}
        </div>
    );
}

function describeStatus(status: number): string {
    switch (status) {
        case 401:
        case 419:
            return 'Die Sitzung ist abgelaufen, es wurde nichts gespeichert. Melde dich in einem neuen Tab an und versuch es hier noch einmal.';
        case 403:
            return 'Das ist nicht erlaubt (Fehler 403).';
        case 404:
            return 'Das gibt es nicht mehr – vielleicht wurde es inzwischen gelöscht (Fehler 404).';
        case 413:
            return 'Die Datei ist zu groß für den Server (Fehler 413).';
        case 503:
            return 'Die Seite wird gerade aktualisiert. Versuch es in einer Minute noch einmal (Fehler 503).';
        default:
            return `Auf dem Server ist etwas schiefgegangen (Fehler ${status}). Einzelheiten stehen im Log.`;
    }
}
