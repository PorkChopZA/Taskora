// Rich-text fields (ADR-15): a Tiptap editor with a small toolbar, limited to the formatting the server keeps
// (App\Casts\SanitizedHtml). Each [data-rich-text] block has a textarea that stays the form field; the editor
// writes its HTML into it on every change. Loaded on demand by app.js.
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

const commands = {
    bold: (chain) => chain.toggleBold(),
    italic: (chain) => chain.toggleItalic(),
    strike: (chain) => chain.toggleStrike(),
    heading: (chain) => chain.toggleHeading({ level: 3 }),
    bulletList: (chain) => chain.toggleBulletList(),
    orderedList: (chain) => chain.toggleOrderedList(),
    blockquote: (chain) => chain.toggleBlockquote(),
    code: (chain) => chain.toggleCode(),
};

const isActive = {
    bold: (editor) => editor.isActive('bold'),
    italic: (editor) => editor.isActive('italic'),
    strike: (editor) => editor.isActive('strike'),
    heading: (editor) => editor.isActive('heading'),
    bulletList: (editor) => editor.isActive('bulletList'),
    orderedList: (editor) => editor.isActive('orderedList'),
    blockquote: (editor) => editor.isActive('blockquote'),
    code: (editor) => editor.isActive('code'),
    link: (editor) => editor.isActive('link'),
};

function toggleLink(editor) {
    if (editor.isActive('link')) {
        editor.chain().focus().unsetLink().run();

        return;
    }

    const href = window.prompt('Link address (https://…)', 'https://');

    if (!href || !/^(https?:\/\/|mailto:)/i.test(href.trim())) {
        return;
    }

    editor.chain().focus().extendMarkRange('link').setLink({ href: href.trim() }).run();
}

function mount(block) {
    if (block.dataset.richTextMounted) {
        return;
    }

    const input = block.querySelector('[data-rich-text-input]');
    const frame = block.querySelector('[data-rich-text-frame]');
    const host = block.querySelector('[data-rich-text-editor]');
    const buttons = [...block.querySelectorAll('[data-rich-text-command]')];

    const editor = new Editor({
        element: host,
        content: input.value,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                underline: false,
                horizontalRule: false,
                link: {
                    openOnClick: false,
                    autolink: true,
                    protocols: ['http', 'https', 'mailto'],
                    HTMLAttributes: { rel: 'noopener noreferrer nofollow', target: '_blank' },
                },
            }),
        ],
        editorProps: { attributes: { class: 'outline-none' } },
        onUpdate: ({ editor: current }) => {
            input.value = current.isEmpty ? '' : current.getHTML();
        },
        onTransaction: ({ editor: current }) => {
            buttons.forEach((button) => {
                button.setAttribute('aria-pressed', String(isActive[button.dataset.richTextCommand]?.(current) ?? false));
            });
        },
    });

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            const command = button.dataset.richTextCommand;

            if (command === 'link') {
                toggleLink(editor);
            } else {
                commands[command](editor.chain().focus()).run();
            }
        });
    });

    block.querySelector('[data-rich-text-label]')?.addEventListener('click', (event) => {
        event.preventDefault();
        editor.commands.focus();
    });

    input.hidden = true;
    frame.hidden = false;
    block.dataset.richTextMounted = 'true';
}

export function mountRichText(root = document) {
    root.querySelectorAll('[data-rich-text]').forEach(mount);
}
