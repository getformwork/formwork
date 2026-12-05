import type { EditorState } from "prosemirror-state";
import { Plugin, TextSelection } from "prosemirror-state";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { getArrowDirection } from "./markdown-inline-code";
import { schema } from "./markdown-schema";

/**
 * Get the image next to the cursor, with its position and the side of the cursor, preferring the
 * one after it, or `null` if the cursor is not next to an image or is in inline code
 */
function getImageAtCursor(state: EditorState): { pos: number; side: "before" | "after" } | null {
    const { $cursor } = state.selection as TextSelection;

    // In inline code next to the image, the cursor is drawn by the code
    if (!$cursor || schema.marks.code.isInSet(state.storedMarks ?? $cursor.marks())) {
        return null;
    }

    if ($cursor.nodeAfter?.type === schema.nodes.image) {
        return { pos: $cursor.pos, side: "before" };
    }

    if ($cursor.nodeBefore?.type === schema.nodes.image) {
        return { pos: $cursor.pos - 1, side: "after" };
    }

    return null;
}

/**
 * Move the cursor over the image next to it with the left and right arrows, from one side of the
 * image to the other, without selecting it
 */
function handleArrow(view: EditorView, event: KeyboardEvent) {
    const direction = getArrowDirection(event);
    const { $cursor } = view.state.selection as TextSelection;
    const image = direction && $cursor ? (direction > 0 ? $cursor.nodeAfter : $cursor.nodeBefore) : null;

    if (!direction || !$cursor || image?.type !== schema.nodes.image) {
        return false;
    }

    view.dispatch(view.state.tr.setSelection(TextSelection.create(view.state.doc, $cursor.pos + direction)).scrollIntoView());
    return true;
}

/**
 * Get the plugin moving the cursor over the images with the arrows and drawing it next to them as
 * tall as them, like next to the blocks, where the browser would draw it as tall as the text
 *
 * The images are still selected when clicked, to replace or delete them
 */
export function imageCursor() {
    return new Plugin({
        props: {
            handleKeyDown: handleArrow,

            decorations(state) {
                const image = getImageAtCursor(state);

                if (!image) {
                    return null;
                }

                return DecorationSet.create(state.doc, [Decoration.node(image.pos, image.pos + 1, { class: `editor-gap-${image.side}` })]);
            },

            // The cursor of the browser is hidden while the one of the image is shown
            attributes(state): Record<string, string> {
                return getImageAtCursor(state) ? { class: "editor-own-cursor" } : {};
            },
        },
    });
}
