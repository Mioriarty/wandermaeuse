import { usePage } from '@inertiajs/react';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import { useEffect, useRef, useState } from 'react';
import LinkDialog, { type LinkTarget } from '@/Components/Admin/LinkDialog';
import type { LinkablePost } from '@/types';

type Props = {
    value: string;
    onChange: (html: string) => void;
};

/**
 * Links are only ever set on purpose, through the dialog: no autolink while
 * typing, no link out of a pasted address. A link to another entry carries
 * its id as data-post-id, from which the server keeps the href current.
 */
const EntryLink = Link.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            postId: {
                default: null,
                parseHTML: (element: HTMLElement) => {
                    const id = Number(element.getAttribute('data-post-id'));
                    return Number.isInteger(id) && id > 0 ? id : null;
                },
                renderHTML: (attributes: Record<string, unknown>) =>
                    attributes.postId ? { 'data-post-id': String(attributes.postId) } : {},
            },
        };
    },
    addPasteRules() {
        return [];
    },
    addInputRules() {
        return [];
    },
}).configure({
    openOnClick: false,
    autolink: false,
    linkOnPaste: false,
    // Set per link: a link to an address opens in a new tab, one to an entry
    // stays in this one.
    HTMLAttributes: { target: null, rel: null },
});

const EXTERNAL = { target: '_blank', rel: 'noopener noreferrer nofollow' };

/**
 * Pasted text from elsewhere comes without its links, so none sneaks in
 * unasked. Copying within the editor keeps them: ProseMirror marks its own
 * clipboard with data-pm-slice.
 */
function stripForeignLinks(html: string): string {
    if (html.includes('data-pm-slice')) return html;
    return html.replace(/<a\b[^>]*>/gi, '').replace(/<\/a\s*>/gi, '');
}

type PendingLink = { from: number; to: number; text: string; target: LinkTarget | null };

/**
 * The writing surface for text blocks.
 *
 * Deliberately small: paragraphs, bold, italic, lists, links. Headings are a
 * block pattern of their own, so they are not offered here - that is what
 * keeps the typographic rhythm of an entry intact.
 */
export default function RichText({ value, onChange }: Props) {
    const posts = usePage<{ linkablePosts?: LinkablePost[] }>().props.linkablePosts ?? [];
    const [pending, setPending] = useState<PendingLink | null>(null);
    const openLinkRef = useRef<() => void>(() => {});

    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: false,
                codeBlock: false,
                horizontalRule: false,
                blockquote: false,
                link: false,
            }),
            EntryLink,
        ],
        content: value,
        onUpdate: ({ editor }) => onChange(editor.getHTML()),
        editorProps: {
            attributes: {
                class: 'prose-column max-w-none min-h-40 px-3 py-3 text-sm focus:outline-none',
            },
            transformPastedHTML: stripForeignLinks,
            handleKeyDown: (_view, event) => {
                if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey) && !event.altKey) {
                    event.preventDefault();
                    openLinkRef.current();
                    return true;
                }
                return false;
            },
        },
    });

    const state = useEditorState({
        editor,
        selector: ({ editor }) => {
            if (!editor) return null;
            const link = editor.getAttributes('link');
            return {
                bold: editor.isActive('bold'),
                italic: editor.isActive('italic'),
                bulletList: editor.isActive('bulletList'),
                orderedList: editor.isActive('orderedList'),
                link: editor.isActive('link')
                    ? { href: (link.href as string | null) ?? '', postId: (link.postId as number | null) ?? null }
                    : null,
            };
        },
    });

    // Keep the surface in step when the block is replaced underneath it,
    // without clobbering what is being typed right now.
    useEffect(() => {
        if (editor && !editor.isFocused && editor.getHTML() !== value) {
            editor.commands.setContent(value, { emitUpdate: false });
        }
    }, [value, editor]);

    if (!editor || !state) {
        return <div className="min-h-40 border border-hairline bg-paper" />;
    }

    // On an existing link the dialog takes the whole of it, else the
    // selection; with nothing selected it inserts the link at the cursor.
    const openLink = () => {
        const inLink = editor.isActive('link');
        if (inLink) editor.commands.extendMarkRange('link');

        const { from, to } = editor.state.selection;
        const attributes = editor.getAttributes('link');
        const href = (attributes.href as string | null) ?? '';
        const postId = Number(attributes.postId) || null;

        setPending({
            from,
            to,
            text: editor.state.doc.textBetween(from, to, ' '),
            target: !inLink ? null : postId ? { kind: 'post', postId, href } : { kind: 'url', href },
        });
    };
    openLinkRef.current = openLink;

    const applyLink = (text: string, target: LinkTarget) => {
        if (!pending) return;
        const { from, to } = pending;
        const attributes =
            target.kind === 'post'
                ? { href: target.href, postId: target.postId, target: null, rel: null }
                : { href: target.href, postId: null, ...EXTERNAL };

        if (from !== to && text === pending.text) {
            // Same words: mark them in place, so bold or italic within stays.
            editor.chain().focus().setTextSelection({ from, to }).setMark('link', attributes).setTextSelection(to).run();
            return;
        }

        // New words take on the formatting of what they replace.
        const marks = (from !== to ? (editor.state.doc.nodeAt(from)?.marks ?? []) : editor.state.selection.$from.marks())
            .filter((mark) => mark.type.name !== 'link')
            .map((mark) => mark.toJSON());

        editor
            .chain()
            .focus()
            .insertContentAt({ from, to }, { type: 'text', text, marks: [...marks, { type: 'link', attrs: attributes }] })
            .run();
    };

    const removeLink = () => {
        if (!pending) return;
        editor.chain().focus().setTextSelection({ from: pending.from, to: pending.to }).unsetMark('link').setTextSelection(pending.to).run();
    };

    const linkedPost = state.link?.postId ? posts.find((post) => post.id === state.link?.postId) : undefined;

    return (
        <div className="border border-hairline bg-paper">
            <div className="hairline-b flex flex-wrap gap-px bg-hairline">
                <ToolbarButton active={state.bold} onClick={() => editor.chain().focus().toggleBold().run()}>
                    Fett
                </ToolbarButton>
                <ToolbarButton active={state.italic} onClick={() => editor.chain().focus().toggleItalic().run()}>
                    Kursiv
                </ToolbarButton>
                <ToolbarButton active={state.bulletList} onClick={() => editor.chain().focus().toggleBulletList().run()}>
                    Liste
                </ToolbarButton>
                <ToolbarButton active={state.orderedList} onClick={() => editor.chain().focus().toggleOrderedList().run()}>
                    Nummeriert
                </ToolbarButton>
                <ToolbarButton
                    active={state.link !== null}
                    onClick={openLink}
                    title={state.link ? 'Link bearbeiten (⌘K)' : 'Link einfügen (⌘K)'}
                >
                    {state.link ? 'Link bearbeiten' : 'Link'}
                </ToolbarButton>
            </div>

            {/* Where the link under the cursor goes; in the text itself only
                its words show. */}
            {state.link && (
                <div className="hairline-b flex items-center gap-2 bg-paper-dim px-3 py-1.5 text-xs text-graphite">
                    <span className="shrink-0">→</span>
                    {state.link.postId ? (
                        linkedPost ? (
                            <span className="min-w-0 truncate">
                                Eintrag „{linkedPost.title}“
                                {linkedPost.previewLabel && ` (${linkedPost.previewLabel})`}
                            </span>
                        ) : (
                            <span className="min-w-0 truncate text-error">Gelöschter Eintrag – Leser sehen nur den Text</span>
                        )
                    ) : (
                        <span className="min-w-0 truncate">{state.link.href}</span>
                    )}
                </div>
            )}

            <EditorContent editor={editor} />

            {pending && (
                <LinkDialog
                    initialText={pending.text}
                    initialTarget={pending.target}
                    onApply={applyLink}
                    onRemove={pending.target ? removeLink : undefined}
                    onClose={() => {
                        setPending(null);
                        editor.commands.focus();
                    }}
                />
            )}
        </div>
    );
}

function ToolbarButton({
    children,
    onClick,
    active,
    title,
}: {
    children: string;
    onClick: () => void;
    active: boolean;
    title?: string;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            title={title}
            className={`label-xs min-h-9 px-3 ${active ? 'bg-ink text-paper' : 'bg-paper text-graphite hover:text-ink'}`}
        >
            {children}
        </button>
    );
}
