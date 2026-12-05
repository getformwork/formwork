import type { Mark, MarkType, Node, NodeType } from "prosemirror-model";
import type { Command, EditorState, Transaction } from "prosemirror-state";
import { NodeSelection, TextSelection } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";

export { lift, setBlockType, toggleMark, wrapIn } from "prosemirror-commands";
export { sinkListItem, wrapInList } from "prosemirror-schema-list";

import { toggleMark as baseToggleMark } from "prosemirror-commands";
import { redo as historyRedo, undo as historyUndo, redoDepth, undoDepth } from "prosemirror-history";
import { CellSelection, isInTable } from "prosemirror-tables";
import { app } from "../../services/app";
import { $ } from "../../utils/selectors";
import type { ImagePicker } from "../inputs/image-picker";
import { schema } from "./markdown-schema";

/**
 * Open the modal to insert or edit a link
 */
export const insertLink: Command = (state, dispatch, view) => {
    // Code blocks do not allow links
    if (!state.selection.$from.parent.type.allowsMarkType(schema.marks.link)) {
        return false;
    }

    if (!dispatch) {
        return true;
    }

    if (!view) {
        return false;
    }

    let { from, to } = state.selection;

    // The link is changed only if the selection is inside it, otherwise the selection is linked
    const linkRange = getMarkRange(state, schema.marks.link);
    const range = linkRange && from >= linkRange.from && to <= linkRange.to ? linkRange : null;

    if (range) {
        from = range.from;
        to = range.to;
    }

    const selectedText = state.doc.textBetween(from, to);

    const { linkModal } = app.modals;

    const textInput = $('[id="linkModal.text"]', linkModal.element) as HTMLInputElement;
    const uriInput = $('[id="linkModal.uri"]', linkModal.element) as HTMLInputElement;
    const removeCommand = $('[data-command="remove-link"]', linkModal.element) as HTMLButtonElement;

    removeCommand.disabled = !range;
    textInput.value = selectedText;

    if (range) {
        uriInput.value = range.mark.attrs.href;
        uriInput.setSelectionRange(0, uriInput.value.length);
    } else {
        uriInput.value = "https://";
        uriInput.setSelectionRange(8, 8);
    }

    linkModal.onOpen(() => {
        uriInput.focus();
    });

    linkModal.onCommand("insert-link", (modal) => {
        if (uriInput.value) {
            const text = textInput.value || uriInput.value;
            if (range && range.mark.attrs.href === uriInput.value && selectedText === text) {
                modal.close();
                return;
            }
            const linkMark = schema.marks.link.create({ href: uriInput.value });
            // The formatting of the text is kept unless the text changes
            const tr = text === selectedText ? view.state.tr.removeMark(from, to, schema.marks.link) : view.state.tr.insertText(text, from, to);
            dispatch(tr.addMark(from, from + text.length, linkMark));
        } else {
            dispatch(view.state.tr.removeMark(from, to, schema.marks.link));
        }
        modal.close();
    });

    linkModal.onCommand("remove-link", (modal) => {
        dispatch(view.state.tr.removeMark(from, to, schema.marks.link));
        modal.close();
    });

    linkModal.onClose(() => {
        updateView(view);
        view.focus();
    });

    linkModal.open();

    return true;
};

/**
 * Remove the link at the selection
 */
export const removeLink: Command = (state, dispatch, view) => {
    let { from, to } = state.selection;

    const range = getMarkRange(state, schema.marks.link);

    if (!dispatch) {
        return !!range;
    }

    if (!view) {
        return false;
    }

    if (range && from >= range.from && to <= range.to) {
        from = range.from;
        to = range.to;
    }

    dispatch(view.state.tr.removeMark(from, to, schema.marks.link));

    return true;
};

/**
 * Return whether the selection is in a code block or in a block of raw HTML
 */
export function isInCodeBlock(state: EditorState) {
    return state.selection.$from.parent.type.spec.code === true;
}

/**
 * Return whether the selection is in a code block or a table, or is an image or a horizontal rule:
 * the blocks inside or in place of which the other blocks are not inserted
 */
export function isInBlock(state: EditorState) {
    const { selection } = state;
    const { image, horizontal_rule } = schema.nodes;

    if (selection instanceof NodeSelection && (selection.node.type === image || selection.node.type === horizontal_rule)) {
        return true;
    }

    return isInCodeBlock(state) || isInTable(state);
}

/**
 * Insert a block in place of the selection, adding a paragraph after it when nothing follows it so
 * that the cursor can leave it, and return the position of the block, or `-1` if it is not found
 */
export function insertBlock(tr: Transaction, node: Node) {
    tr.replaceSelectionWith(node);

    let position = -1;

    tr.doc.descendants((child, pos) => {
        if (child === node) {
            position = pos;
        }
        return position < 0 && !child.isTextblock;
    });

    if (position >= 0) {
        const after = position + node.nodeSize;
        if (!tr.doc.resolve(after).nodeAfter) {
            tr.insert(after, schema.nodes.paragraph.create());
        }
    }

    return position;
}

/**
 * Insert an empty code block in place of the selection, with the cursor in it, except in or in
 * place of other blocks
 */
export const insertCodeBlock: Command = (state, dispatch) => {
    const { code_block } = schema.nodes;

    if (isInBlock(state) || !canInsert(state, code_block)) {
        return false;
    }

    if (dispatch) {
        const tr = state.tr;
        const position = insertBlock(tr, code_block.create());
        if (position >= 0) {
            tr.setSelection(TextSelection.create(tr.doc, position + 1));
        }
        dispatch(tr.scrollIntoView());
    }

    return true;
};

/**
 * Insert a horizontal rule in place of the selection, except in or in place of other blocks
 */
export const insertHorizontalRule: Command = (state, dispatch) => {
    const { horizontal_rule } = schema.nodes;

    if (isInBlock(state) || !canInsert(state, horizontal_rule)) {
        return false;
    }

    dispatch?.(state.tr.replaceSelectionWith(horizontal_rule.create()).scrollIntoView());
    return true;
};

/**
 * Open the modal to insert an image
 */
export const insertImage: Command = (state, dispatch, view) => {
    const { selection } = state;
    // A selected image is replaced with the chosen one, and images are allowed in the cells of the
    // tables, though not in place of selected cells
    const imageSelected = selection instanceof NodeSelection && selection.node.type === schema.nodes.image;
    const inCell = isInTable(state) && !(selection instanceof CellSelection);

    if ((isInBlock(state) && !imageSelected && !inCell) || !canInsert(state, schema.nodes.image)) {
        return false;
    }

    if (!dispatch) {
        return true;
    }
    if (view) {
        const { imagesModal } = app.modals;

        imagesModal.onBeforeOpen((modal) => {
            const imagePicker = modal.form?.inputs[`${imagesModal.element.id}[imagepicker]`] as ImagePicker;
            imagePicker.update();
        });

        imagesModal.open();

        imagesModal.onCommand("pick-image", (modal) => {
            const selected = $(".image-picker-thumbnail.selected", modal.element);

            if (selected && view) {
                // Files of the page are relative to its route
                const filename = selected.dataset.filename;
                view.dispatch(
                    state.tr.replaceSelectionWith(
                        schema.nodes.image.createAndFill({
                            src: filename,
                            alt: "",
                        }) as Node,
                    ),
                );
                view.focus();
            }

            modal.close();
        });
    }
    return true;
};

/**
 * Undo the last change
 */
export const undo: Command = (state, dispatch, view) => {
    if (!dispatch) {
        return undoDepth(state) > 0;
    }
    return historyUndo(state, dispatch, view);
};

/**
 * Redo the last undone change
 */
export const redo: Command = (state, dispatch, view) => {
    if (!dispatch) {
        return redoDepth(state) > 0;
    }
    return historyRedo(state, dispatch, view);
};

/**
 * Scroll the selection into view without adding to the history
 */
export function updateView(view: EditorView) {
    const tr = view.state.tr.scrollIntoView();
    tr.setMeta("addToHistory", false);
    view.dispatch(tr);
}

/**
 * Return whether a node can be inserted at the selection
 */
export function canInsert(state: EditorState, nodeType: NodeType) {
    const $from = state.selection.$from;
    for (let d = $from.depth; d >= 0; d--) {
        const index = $from.index(d);
        if ($from.node(d).canReplaceWith(index, index, nodeType)) {
            return true;
        }
    }
    return false;
}

/**
 * Get the command toggling a mark of the formatting, adding it to all the selection when a part of
 * it does not have it, and removing it only when all the selection has it, consistently with
 * `isMarkActive()`
 */
export function toggleFormat(type: MarkType): Command {
    return baseToggleMark(type, null, { removeWhenPresent: false });
}

/**
 * Return whether a mark is active at the selection: at the cursor, or in all the text selected
 */
export function isMarkActive(state: EditorState, type: MarkType) {
    const { from, $from, to, empty } = state.selection;

    if (empty) {
        return !!type.isInSet(state.storedMarks || $from.marks());
    }

    let hasText = false;
    let allMarked = true;

    state.doc.nodesBetween(from, to, (node) => {
        if (node.isText) {
            hasText = true;
            allMarked &&= !!type.isInSet(node.marks);
        }
        return allMarked;
    });

    return hasText && allMarked;
}

/**
 * Get the range of the text having a mark at the cursor
 *
 * The range spans the adjacent texts with the same mark, e.g. the parts of a link with different
 * formatting
 *
 * @returns Range and mark, or `null` if the cursor is not in a text having the mark
 */
export function getMarkRange(state: EditorState, markType: MarkType): { from: number; to: number; mark: Mark } | null {
    const { $from } = state.selection;
    const parent = $from.parent;

    let range: { from: number; to: number; mark: Mark } | null = null;
    let current: { from: number; to: number; mark: Mark } | null = null;
    let position = $from.start();

    for (let index = 0; index < parent.childCount; index++) {
        const node = parent.child(index);
        const mark = node.isText ? markType.isInSet(node.marks) : undefined;
        const nodeEnd = position + node.nodeSize;

        if (mark && current?.mark.eq(mark)) {
            current.to = nodeEnd;
        } else {
            current = mark ? { from: position, to: nodeEnd, mark } : null;
        }

        // A later range containing the cursor at its start is preferred
        if (current && current.from <= $from.pos && current.to >= $from.pos) {
            range = current;
        }

        position = nodeEnd;
    }

    return range;
}
