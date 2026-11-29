import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import MiniPlayer from '@/Components/MiniPlayer';
import type { SharedProps } from '@/types';

const NAV = [
    { href: '/blog', label: 'Einträge' },
    { href: '/reise', label: 'Die Route' },
    { href: '/newsletter', label: 'Newsletter' },
];

/**
 * Nur angemeldet: der Weg in die Verwaltung und der Schalter, ob die Listen
 * Entwuerfe zeigen. Beides steht im Akzent und hinter einem Strich, damit es
 * sich nicht wie ein Teil der Seite liest, die Leser sehen.
 */
function DraftSwitch({ on, className }: { on: boolean; className: string }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={on}
            onClick={() => router.put('/admin/entwuerfe-anzeigen', { show: !on }, { preserveScroll: true })}
            className={`label-xs items-center gap-2 text-accent transition-colors hover:text-ink ${className}`}
        >
            <span aria-hidden className={`size-2.5 border border-current ${on ? 'bg-current' : ''}`} />
            Entwürfe zeigen
        </button>
    );
}

/**
 * editHref: auf einer Seite, die sich bearbeiten laesst (ein Eintrag), steht
 * statt des Entwurf-Schalters ein Weg in den Editor - dort gibt es keine
 * Liste, die der Schalter aendern koennte.
 */
export default function PublicLayout({ children, editHref }: { children: ReactNode; editHref?: string }) {
    const { url, props } = usePage<SharedProps>();
    const [menuOpen, setMenuOpen] = useState(false);
    const flash = props.flash;
    const loggedIn = props.auth.user !== null;

    // Any navigation closes the menu, including the browser back button.
    useEffect(() => setMenuOpen(false), [url]);

    return (
        <div className="flex min-h-screen flex-col">
            {/*
              Keine Trennlinie unter der Kopfleiste: auf der Startseite soll das
              Titelbild ohne Kante anschliessen. Die Leiste traegt ihren eigenen
              Hintergrund, damit der Text darunter beim Scrollen lesbar bleibt.
            */}
            <header className="sticky top-0 z-50 bg-paper/90 backdrop-blur-sm">
                <div className="mx-auto flex h-14 max-w-[100rem] items-center justify-between px-5 sm:h-18 sm:px-8">
                    <Link href="/" className="flex min-h-11 items-center font-display text-2xl font-medium leading-none sm:text-[1.75rem]">
                        Wandermäuse
                    </Link>

                    <nav className="hidden items-center gap-9 sm:flex" aria-label="Hauptnavigation">
                        {NAV.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={`label-xs transition-colors hover:text-accent ${
                                    url.startsWith(item.href) ? 'text-ink' : 'text-graphite'
                                }`}
                            >
                                {item.label}
                            </Link>
                        ))}
                        {loggedIn && (
                            <>
                                <span aria-hidden className="h-4 w-px bg-hairline" />
                                <Link href="/admin" className="label-xs text-accent transition-colors hover:text-ink">
                                    Verwaltung
                                </Link>
                                {editHref ? (
                                    <Link href={editHref} className="label-xs text-accent transition-colors hover:text-ink">
                                        Bearbeiten
                                    </Link>
                                ) : (
                                    <DraftSwitch on={props.auth.listsDrafts} className="flex" />
                                )}
                            </>
                        )}
                    </nav>

                    <button
                        type="button"
                        onClick={() => setMenuOpen((open) => !open)}
                        aria-expanded={menuOpen}
                        aria-controls="mobile-nav"
                        className="label-xs -mr-2 flex h-11 items-center px-2 sm:hidden"
                    >
                        {menuOpen ? 'Schließen' : 'Menü'}
                    </button>
                </div>

                {menuOpen && (
                    <nav id="mobile-nav" className="hairline-t bg-paper sm:hidden" aria-label="Hauptnavigation">
                        {NAV.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className="label-xs hairline-b flex min-h-14 items-center px-5 last:border-b-0"
                            >
                                {item.label}
                            </Link>
                        ))}
                        {loggedIn && (
                            <div className="bg-paper-dim">
                                <Link
                                    href="/admin"
                                    className="label-xs hairline-b flex min-h-14 items-center px-5 text-accent"
                                >
                                    Verwaltung
                                </Link>
                                {editHref ? (
                                    <Link href={editHref} className="label-xs flex min-h-14 items-center px-5 text-accent">
                                        Bearbeiten
                                    </Link>
                                ) : (
                                    <DraftSwitch on={props.auth.listsDrafts} className="flex min-h-14 w-full px-5" />
                                )}
                            </div>
                        )}
                    </nav>
                )}
            </header>

            {flash?.success && (
                <p role="status" className="bg-ink px-5 py-3 text-center text-sm text-paper sm:px-8">
                    {flash.success}
                </p>
            )}
            {flash?.error && (
                <p role="alert" className="bg-error px-5 py-3 text-center text-sm text-paper sm:px-8">
                    {flash.error}
                </p>
            )}

            <main className="flex-1">{children}</main>

            <MiniPlayer />

            <footer className="hairline-t mt-24 sm:mt-32">
                <div className="mx-auto max-w-[100rem] px-5 py-12 sm:px-8 sm:py-16">
                    <div className="flex flex-col gap-10 sm:flex-row sm:justify-between">
                        <div>
                            <p className="font-display text-3xl leading-none sm:text-4xl">Wandermäuse</p>
                            <p className="mt-4 max-w-xs text-sm leading-relaxed text-graphite">
                                Ein Reisetagebuch aus Süd- und Mittelamerika – mit Bildern und Karte.
                            </p>
                        </div>
                        <nav className="-my-3 flex flex-col" aria-label="Rechtliches">
                            <Link
                                href="/impressum"
                                className="label-xs flex min-h-11 items-center text-graphite hover:text-ink"
                            >
                                Impressum
                            </Link>
                            <Link
                                href="/datenschutz"
                                className="label-xs flex min-h-11 items-center text-graphite hover:text-ink"
                            >
                                Datenschutz
                            </Link>
                            <a
                                href="/feed.xml"
                                className="label-xs flex min-h-11 items-center text-graphite hover:text-ink"
                            >
                                RSS
                            </a>
                        </nav>
                    </div>
                </div>
            </footer>
        </div>
    );
}
