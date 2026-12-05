import { baseKeymap } from "prosemirror-commands";
import { closeHistory, history } from "prosemirror-history";
import { keymap } from "prosemirror-keymap";
import type { Node as ProseMirrorNode } from "prosemirror-model";
import type { Transaction } from "prosemirror-state";
import { EditorState, Plugin } from "prosemirror-state";
import { tableEditing } from "prosemirror-tables";
import { Decoration, DecorationSet, type DirectEditorProps, EditorView } from "prosemirror-view";
import { app } from "../../services/app";
import { resolveUri } from "../../utils/uri";
import { blockGap, buildBlockGapKeymap } from "./markdown-block-gap";
import { codeHandle } from "./markdown-code-handle";
import { codeHighlight } from "./markdown-code-highlight";
import { getMarkdownOffset, getSelectionAtOffset } from "./markdown-cursor";
import { markdownDrop } from "./markdown-drop";
import { htmlBlocks } from "./markdown-html";
import { imageCursor } from "./markdown-image-cursor";
import { imageHandle } from "./markdown-image-handle";
import { inlineCodeCursor } from "./markdown-inline-code";
import { buildInputRules } from "./markdown-input-rules";
import { buildKeymap } from "./markdown-keymap";
import { linkTooltip } from "./markdown-link-tooltip";
import { menuPlugin } from "./markdown-menu";
import { markdownParser, markdownSerializer, schema } from "./markdown-schema";
import { tableHandles } from "./markdown-table-handles";
import { tableSelection } from "./markdown-table-selection";
import { buildTableKeymap, normalizeTables } from "./markdown-tables";
import type { Toolbar } from "./toolbar";

/**
 * Marks the transactions that bring in the content changed while the editor was removed
 */
const SYNC_META = "markdownViewSync";

/**
 * Holds the options of the Markdown editor
 */
export interface MarkdownViewOptions {
    editable?: boolean;
    /**
     * URI of the page, against which the relative URIs of links and images are resolved
     */
    baseUri?: string;
    placeholder?: string;
    attributes?: Record<string, string>;
    /**
     * Toolbar to which the buttons of the editor are added
     */
    toolbar?: Toolbar;
}

/**
 * Wraps the Markdown editor (ProseMirror)
 *
 * The handler is called with the Markdown every time the document changes
 */
export class MarkdownView {
    /**
     * ProseMirror view
     */
    view: EditorView;

    /**
     * Element the editor is added to
     */
    private readonly target: Element;

    /**
     * Properties of the editor, kept to show it again once removed
     */
    private readonly props: Omit<DirectEditorProps, "state">;

    /**
     * Markdown the input last had from the editor or gave to it, which tells whether the content
     * changed while the editor was removed, unlike the Markdown of the document, which can be written
     * in another way
     */
    private lastContent: string;

    constructor(id: string, target: Element, content: string, inputEventHandler: (content: string) => void, options: MarkdownViewOptions = {}) {
        const baseUri = options.baseUri ?? app.config.siteUri;

        this.target = target;
        this.lastContent = content;

        this.props = {
            attributes: options.attributes,
            editable: () => options.editable ?? true,
            nodeViews: {
                // Images are shown resolving their source as the site does, without changing the
                // content, in a wrapper that can show their selection over them, like for the cells
                image(node) {
                    const wrapper = document.createElement("span");
                    wrapper.className = "editor-image";
                    const image = document.createElement("img");
                    image.src = resolveUri(node.attrs.src, app.config.siteUri, baseUri);
                    image.alt = node.attrs.alt ?? "";
                    if (node.attrs.title) {
                        image.title = node.attrs.title;
                    }
                    wrapper.append(image);
                    return { dom: wrapper };
                },
            },
            dispatchTransaction: (tr: Transaction) => {
                this.view.updateState(this.view.state.apply(tr));
                // The content brought in from the other editor is already the one of the input
                if (tr.docChanged && !tr.getMeta(SYNC_META)) {
                    this.lastContent = markdownSerializer.serialize(this.view.state.doc);
                    inputEventHandler(this.lastContent);
                }
            },
        };

        this.view = new EditorView(target, {
            ...this.props,
            state: EditorState.create({
                doc: markdownParser.parse(content),
                plugins: [
                    // Comes first, so that no other plugin handles the clicks on the grip
                    resizeGripPlugin(),
                    buildInputRules(schema),
                    // Handles the arrows at the boundaries of inline code before the other plugins
                    inlineCodeCursor(),
                    // Moves over the images with the arrows before the other plugins select them
                    imageCursor(),
                    // Handles the keys over the tables in a selection before the keymaps
                    tableSelection(),
                    keymap(buildBlockGapKeymap()),
                    keymap(buildTableKeymap()),
                    keymap(buildKeymap(schema)),
                    keymap(baseKeymap),
                    history(),
                    ...(options.toolbar ? [menuPlugin(id, options.toolbar)] : []),
                    placeholderPlugin(options.placeholder ?? ""),
                    linkTooltip(baseUri),
                    codeHighlight(),
                    htmlBlocks(),
                    normalizeTables(),
                    blockGap(),
                    markdownDrop(),
                    ...(options.toolbar ? [tableHandles(id), codeHandle(id), imageHandle(id)] : []),
                    new Plugin({
                        props: {
                            handleDOMEvents: {
                                focus: () => target.classList.add("focused"),
                                blur: () => target.classList.remove("focused"),
                            },
                        },
                    }),
                    // Handles the mouse and arrow keys in the tables, so it comes last
                    tableEditing(),
                ],
            }),
        });
    }

    /**
     * Get the content of the editor as Markdown
     */
    get content() {
        return markdownSerializer.serialize(this.view.state.doc);
    }

    /**
     * Set the content of the editor from Markdown
     */
    set content(value: string) {
        this.lastContent = value;
        this.view.updateState(
            EditorState.create({
                doc: markdownParser.parse(value),
                plugins: this.view.state.plugins,
            }),
        );
    }

    /**
     * Get the offset of the cursor in the Markdown of the content
     */
    getCursorOffset(markdown: string) {
        return getMarkdownOffset(this.view.state, markdown);
    }

    /**
     * Place the cursor at an offset of the Markdown of the content, scrolling the editor to show it
     * in its middle
     */
    setCursorOffset(markdown: string, offset: number) {
        const { state } = this.view;
        const selection = getSelectionAtOffset(state.doc, markdown, offset);
        this.view.dispatch(state.tr.setSelection(selection));

        // The editor scrolls to the selection only when it has the focus, which it has not yet
        const cursor = this.view.coordsAtPos(selection.head);
        const editor = this.view.dom.getBoundingClientRect();
        if (cursor.top < editor.top || cursor.bottom > editor.bottom) {
            this.view.dom.scrollTop += cursor.top - editor.top - (editor.height - (cursor.bottom - cursor.top)) / 2;
        }
    }

    /**
     * Return whether the editor is editable
     */
    get editable() {
        return this.view.props.editable ? this.view.props.editable(this.view.state) : true;
    }

    /**
     * Make the editor editable or read-only
     */
    set editable(value: boolean) {
        this.props.editable = () => value;
        this.view.setProps({ editable: this.props.editable });
    }

    /**
     * Focus the editor
     */
    focus() {
        this.view.focus();
    }

    /**
     * Show again the removed editor, with its state and its history, and a content, which, if changed
     * meanwhile, comes in as a single change that can be undone
     */
    show(content: string) {
        this.view = new EditorView(this.target, { ...this.props, state: this.view.state });

        if (content !== this.lastContent) {
            this.lastContent = content;
            this.replaceChanged(markdownParser.parse(content));
        }
    }

    /**
     * Replace the part of the document that differs from another, as a single change that can be
     * undone, keeping the cursor near its place
     */
    private replaceChanged(doc: ProseMirrorNode) {
        const { state } = this.view;
        const start = state.doc.content.findDiffStart(doc.content);
        const end = state.doc.content.findDiffEnd(doc.content);

        if (start === null || !end) {
            return;
        }

        // The ends of the change do not go back past its start when a part repeats
        let { a, b } = end;
        const overlap = start - Math.min(a, b);
        if (overlap > 0) {
            a += overlap;
            b += overlap;
        }

        const tr = closeHistory(state.tr.replace(start, a, doc.slice(start, b))).setMeta(SYNC_META, true);
        this.view.dispatch(tr);

        // The changes made next are another one
        this.view.dispatch(closeHistory(this.view.state.tr));
    }

    /**
     * Remove the editor
     */
    destroy() {
        this.view.destroy();
    }
}

/**
 * Size of the corner of the editor where the browser shows the grip resizing it
 */
const RESIZE_GRIP_SIZE = 16;

/**
 * Get the plugin leaving the grip resizing the editor to the browser
 *
 * ProseMirror prevents the default of the clicks to handle the selection by itself, which would
 * stop the browser from resizing the editor
 */
function resizeGripPlugin() {
    return new Plugin({
        props: {
            handleDOMEvents: {
                mousedown(view, event) {
                    const rect = view.dom.getBoundingClientRect();
                    return getComputedStyle(view.dom).resize !== "none" && rect.right - event.clientX <= RESIZE_GRIP_SIZE && rect.bottom - event.clientY <= RESIZE_GRIP_SIZE;
                },
            },
        },
    });
}

/**
 * Get the plugin that shows a placeholder when the document is empty
 *
 * @param text Text of the placeholder
 */
function placeholderPlugin(text: string) {
    if (!text) {
        return new Plugin({});
    }

    return new Plugin({
        props: {
            decorations(state: EditorState) {
                const isEmpty = state.doc.childCount === 1 && state.doc?.firstChild?.isTextblock && state.doc?.firstChild.content.size === 0;

                if (!isEmpty) {
                    return null;
                }

                const placeholder = document.createElement("span");
                placeholder.className = "pm-placeholder";
                placeholder.textContent = text;

                return DecorationSet.create(state.doc, [Decoration.widget(1, placeholder, { side: 1 })]);
            },
        },
    });
}
