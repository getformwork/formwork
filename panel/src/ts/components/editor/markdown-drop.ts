import { Fragment, Slice } from "prosemirror-model";
import { Plugin, PluginKey, Selection } from "prosemirror-state";
import { dropPoint } from "prosemirror-transform";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { markdownParser, schema } from "./markdown-schema";

/**
 * Type of the Markdown dragged into the editors, like the one of the files
 */
export const MARKDOWN_DRAG_TYPE = "text/markdown";

const dropCursorKey = new PluginKey<number | null>("dropCursor");

/**
 * Content standing for the one dropped while it is dragged, when the browser does not let it be read
 */
const draggedSlice = new Slice(Fragment.from(schema.nodes.paragraph.create(null, schema.nodes.image.create({ src: "" }))), 1, 1);

/**
 * Get the position in the document where the content dragged under the pointer is dropped, or
 * `null` if outside of the document
 *
 * Next to a paragraph, like in the space below the only one of an empty editor, the content goes
 * inside it. Where it cannot be, like in code blocks, it goes before or after the block, in a new
 * paragraph
 */
function getDropPosition(view: EditorView, event: DragEvent) {
    const position = view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos;

    if (position === undefined) {
        return null;
    }

    const $position = view.state.doc.resolve(position);
    let near = position;

    if (!$position.parent.inlineContent) {
        near = $position.nodeBefore?.isTextblock ? position - 1 : $position.nodeAfter?.isTextblock ? position + 1 : position;
    }

    const target = dropPoint(view.state.doc, near, draggedSlice);

    if (target !== null) {
        return target;
    }

    // Inside a block where the content cannot be, the one under the pointer goes before or after it
    const $near = view.state.doc.resolve(near);

    if (!$near.parent.inlineContent) {
        return near;
    }

    return near <= ($near.start() + $near.end()) / 2 ? $near.before() : $near.after();
}

/**
 * Show the cursor where the dragged Markdown would be dropped, or hide it with `null`
 */
function setDropCursor(view: EditorView, position: number | null) {
    if (dropCursorKey.getState(view.state) !== position) {
        view.dispatch(view.state.tr.setMeta(dropCursorKey, position));
    }
}

/**
 * Get the plugin dropping the Markdown dragged into the editor, like the one of the files, showing
 * the cursor where it is dropped while it is dragged
 */
export function markdownDrop() {
    return new Plugin<number | null>({
        key: dropCursorKey,

        state: {
            init: () => null,
            apply: (tr, position) => {
                const meta: number | null | undefined = tr.getMeta(dropCursorKey);
                return meta !== undefined ? meta : position !== null ? tr.mapping.map(position) : null;
            },
        },

        props: {
            decorations(state) {
                const position = dropCursorKey.getState(state);

                if (position === null || position === undefined) {
                    return null;
                }

                const { nodeBefore, nodeAfter, parent } = state.doc.resolve(position);

                if (parent.inlineContent) {
                    const cursor = document.createElement("span");
                    cursor.className = "editor-cursor editor-drop-cursor";
                    return DecorationSet.create(state.doc, [Decoration.widget(position, cursor, { key: "drop-cursor" })]);
                }

                // Between blocks the cursor is drawn at their side, like the one of the selection
                if (nodeBefore) {
                    return DecorationSet.create(state.doc, [Decoration.node(position - nodeBefore.nodeSize, position, { class: "editor-gap-after editor-drop-cursor" })]);
                }

                return nodeAfter ? DecorationSet.create(state.doc, [Decoration.node(position, position + nodeAfter.nodeSize, { class: "editor-gap-before editor-drop-cursor" })]) : null;
            },

            handleDOMEvents: {
                dragover(view, event) {
                    if (event.dataTransfer?.types.includes(MARKDOWN_DRAG_TYPE)) {
                        setDropCursor(view, getDropPosition(view, event));
                    }
                    return false;
                },

                dragleave(view, event) {
                    if (!(event.relatedTarget instanceof Node && view.dom.contains(event.relatedTarget))) {
                        setDropCursor(view, null);
                    }
                    return false;
                },

                drop(view) {
                    setDropCursor(view, null);
                    return false;
                },
            },

            handleDrop(view, event) {
                const markdown = event.dataTransfer?.getData(MARKDOWN_DRAG_TYPE);
                const position = markdown ? getDropPosition(view, event) : null;

                if (!markdown || position === null) {
                    return false;
                }

                // The content is dropped inside the paragraph where it is, or in a new one between blocks
                const slice = new Slice(markdownParser.parse(markdown).content, 1, 1);
                const tr = view.state.tr.replaceRange(position, position, slice);
                tr.setSelection(Selection.near(tr.doc.resolve(tr.mapping.map(position)), -1));
                view.dispatch(tr.scrollIntoView());
                view.focus();
                return true;
            },
        },
    });
}
