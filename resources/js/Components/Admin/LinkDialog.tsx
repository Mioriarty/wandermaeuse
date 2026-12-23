import { usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Button, inputClass } from '@/Components/Admin/Ui';
import type { LinkablePost } from '@/types';

/** What a link points to: another entry, by id, or any address. */
export type LinkTarget = { kind: 'post'; postId: number; href: string } | { kind: 'url'; href: string };

type Props = {
    /** The words the link stands on now: the selection or the existing link. */
    initialText: string;
    /** Set when an existing link is being edited. */
    initialTarget: LinkTarget | null;
    onApply: (text: string, target: LinkTarget) => void;
    /** Only offered for an existing link. */
    onRemove?: () => void;
    onClose: () => void;
};

/**
 * Sets a link in a text block. The words and where they lead are two separate
 * fields, so the reader never sees a bare address unless it is typed as text.
 *
 * A link to another entry keeps that entry's id; the address is filled in
 * anew whenever the text is shown (`App\Support\EntryLinks`), so it survives
 * a change of the entry's URL-Kürzel.
 *
 * Rendered into <body>, as the image picker: the post editor is one big
 * <form>, and Enter in a field here must not save the entry.
 */
export default function LinkDialog({ initialText, initialTarget, onApply, onRemove, onClose }: Props) {
    const posts = usePage<{ linkablePosts?: LinkablePost[] }>().props.linkablePosts ?? [];
    const ref = useRef<HTMLDialogElement | null>(null);
    const textRef = useRef<HTMLInputElement | null>(null);

    const [text, setText] = useState(initialText);
    const [kind, setKind] = useState<'post' | 'url'>(initialTarget?.kind ?? 'post');
    const [postId, setPostId] = useState<number | null>(initialTarget?.kind === 'post' ? initialTarget.postId : null);
    const [url, setUrl] = useState(initialTarget?.kind === 'url' ? initialTarget.href : '');
    const [query, setQuery] = useState('');

    useEffect(() => {
        if (ref.current && !ref.current.open) ref.current.showModal();
        // With words already chosen, the target is what is left to fill in.
        if (initialText === '') textRef.current?.focus();
    }, []);

    const visible = useMemo(() => {
        const needle = fold(query.trim());
        if (needle === '') return posts;
        return posts.filter((post) => fold(`${post.title} ${post.stopName ?? ''} ${post.slug}`).includes(needle));
    }, [posts, query]);

    const chosen = posts.find((post) => post.id === postId) ?? null;
    // An entry linked to that has since been deleted is no longer offered.
    const lostPost = kind === 'post' && postId !== null && chosen === null;
    const href = normalizeUrl(url);

    const target: LinkTarget | null =
        kind === 'post'
            ? chosen
                ? { kind: 'post', postId: chosen.id, href: `/blog/${chosen.slug}` }
                : null
            : href
              ? { kind: 'url', href }
              : null;

    const close = () => ref.current?.close();

    const apply = () => {
        if (!target || text.trim() === '') return;
        onApply(text, target);
        close();
    };

    const choose = (post: LinkablePost) => {
        setPostId(post.id);
        // Without words of its own, a link to an entry reads as its title.
        if (text.trim() === '') setText(post.title);
    };

    return createPortal(
        <dialog
            ref={ref}
            onClose={onClose}
            onClick={(e) => e.target === ref.current && close()}
            onKeyDown={(e) => {
                if (e.key === 'Enter' && !(e.target instanceof HTMLButtonElement)) {
                    e.preventDefault();
                    apply();
                }
            }}
            aria-label={initialTarget ? 'Link bearbeiten' : 'Link einfügen'}
            className="m-auto w-full max-w-xl border border-ink bg-paper p-0 text-ink backdrop:bg-ink/60"
        >
            <div className="hairline-b flex items-center justify-between px-5 py-3">
                <h2 className="label-xs text-graphite">{initialTarget ? 'Link bearbeiten' : 'Link einfügen'}</h2>
                <button
                    type="button"
                    onClick={close}
                    aria-label="Schließen"
                    className="-mr-2 flex h-8 w-8 items-center justify-center text-graphite hover:text-ink"
                >
                    ✕
                </button>
            </div>

            <div className="flex flex-col gap-5 p-5">
                <label className="block">
                    <span className="label-xs block text-graphite">Angezeigter Text</span>
                    <input
                        ref={textRef}
                        className={`${inputClass} mt-2`}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        placeholder="Was im Text steht"
                    />
                </label>

                <div>
                    <span className="label-xs block text-graphite">Ziel</span>
                    <div role="tablist" className="mt-2 grid grid-cols-2 gap-px border border-hairline bg-hairline">
                        <Tab active={kind === 'post'} onClick={() => setKind('post')}>
                            Anderer Eintrag
                        </Tab>
                        <Tab active={kind === 'url'} onClick={() => setKind('url')}>
                            Adresse im Netz
                        </Tab>
                    </div>
                </div>

                {kind === 'post' ? (
                    <div className="flex flex-col gap-2">
                        <input
                            className={inputClass}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Eintrag suchen"
                            aria-label="Eintrag suchen"
                            autoFocus={initialText !== '' && initialTarget?.kind !== 'url'}
                        />
                        <ul className="max-h-72 overflow-y-auto border border-hairline" role="listbox">
                            {visible.map((post) => (
                                <li key={post.id}>
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={post.id === postId}
                                        onClick={() => choose(post)}
                                        className={`hairline-b flex w-full items-baseline justify-between gap-3 px-3 py-2 text-left text-sm ${
                                            post.id === postId ? 'bg-ink text-paper' : 'hover:bg-paper-dim'
                                        }`}
                                    >
                                        <span className="min-w-0 truncate">{post.title}</span>
                                        <span
                                            className={`label-xs shrink-0 ${post.id === postId ? 'text-paper/70' : 'text-graphite'}`}
                                        >
                                            {[post.previewLabel, post.stopName].filter(Boolean).join(' · ')}
                                        </span>
                                    </button>
                                </li>
                            ))}
                            {visible.length === 0 && (
                                <li className="px-3 py-3 text-sm text-graphite">
                                    {posts.length === 0 ? 'Noch keine anderen Einträge.' : 'Kein Eintrag passt.'}
                                </li>
                            )}
                        </ul>
                        {lostPost ? (
                            <p className="text-xs text-error">
                                Der verlinkte Eintrag ist gelöscht. Leser sehen nur noch den Text – such dir einen
                                anderen aus oder entferne den Link.
                            </p>
                        ) : (
                            <p className="text-xs text-graphite">
                                Der Link folgt dem Eintrag, auch wenn sich sein URL-Kürzel ändert. Solange er nicht
                                veröffentlicht ist, sehen Leser an dieser Stelle nur den Text.
                            </p>
                        )}
                    </div>
                ) : (
                    <label className="block">
                        <span className="label-xs block text-graphite">Adresse</span>
                        <input
                            className={`${inputClass} mt-2`}
                            value={url}
                            onChange={(e) => setUrl(e.target.value)}
                            placeholder="https://…"
                            autoFocus={initialText !== '' || initialTarget?.kind === 'url'}
                            inputMode="url"
                        />
                        <span className={`mt-1 block text-xs ${url.trim() !== '' && !href ? 'text-error' : 'text-graphite'}`}>
                            {url.trim() !== '' && !href
                                ? 'Das ist keine Adresse, die sich öffnen lässt.'
                                : 'Öffnet in einem neuen Tab. Auch mailto: geht.'}
                        </span>
                    </label>
                )}
            </div>

            <div className="hairline-t flex items-center justify-between gap-3 px-5 py-3">
                <div>
                    {onRemove && (
                        <Button
                            variant="danger"
                            onClick={() => {
                                onRemove();
                                close();
                            }}
                        >
                            Link entfernen
                        </Button>
                    )}
                </div>
                <div className="flex gap-3">
                    <Button variant="ghost" onClick={close}>
                        Abbrechen
                    </Button>
                    <Button onClick={apply} disabled={!target || text.trim() === ''}>
                        Übernehmen
                    </Button>
                </div>
            </div>
        </dialog>,
        document.body,
    );
}

function Tab({ active, onClick, children }: { active: boolean; onClick: () => void; children: string }) {
    return (
        <button
            type="button"
            role="tab"
            aria-selected={active}
            onClick={onClick}
            className={`label-xs min-h-9 px-3 ${active ? 'bg-ink text-paper' : 'bg-paper text-graphite hover:text-ink'}`}
        >
            {children}
        </button>
    );
}

/**
 * The address as typed, made openable, or null. "www.example.org" gets its
 * https://, a bare e-mail address its mailto:. Anything with another scheme
 * than these is refused, javascript: first of all.
 */
export function normalizeUrl(raw: string): string | null {
    const url = raw.trim();
    if (url === '' || /\s/.test(url)) return null;
    if (/^(https?:\/\/[^/?#]+|mailto:.+|tel:.+)/i.test(url)) return url;
    if (/^[a-z][a-z0-9+.-]*:/i.test(url)) return null;
    if (url.startsWith('/') || url.startsWith('#')) return url;
    if (/^[^@/]+@[^@/]+\.[^@/]+$/.test(url)) return `mailto:${url}`;
    if (/^[^/]+\.[^/]+/.test(url)) return `https://${url}`;
    return null;
}

function fold(text: string): string {
    return text.toLocaleLowerCase('de').normalize('NFD').replace(/\p{M}/gu, '');
}
