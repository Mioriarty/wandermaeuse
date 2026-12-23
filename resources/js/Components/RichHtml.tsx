import { router } from '@inertiajs/react';
import type { MouseEvent } from 'react';

/**
 * Text from the editor, as stored. A link to another entry (one without a
 * target of its own) goes through Inertia like any other link on the site,
 * instead of loading the whole page anew; links to other sites, and clicks
 * with a modifier key, are left to the browser.
 */
export default function RichHtml({ html, className }: { html: string; className?: string }) {
    const follow = (event: MouseEvent<HTMLDivElement>) => {
        if (event.defaultPrevented || event.button !== 0) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const anchor = (event.target as HTMLElement).closest('a');
        const href = anchor?.getAttribute('href');
        if (!anchor || !href || anchor.target || !href.startsWith('/') || href.startsWith('//')) return;

        event.preventDefault();
        router.visit(href);
    };

    return <div className={className} onClick={follow} dangerouslySetInnerHTML={{ __html: html }} />;
}
