import type { Node, NodeRange, NodeType, ResolvedPos } from "prosemirror-model";
import { Slice } from "prosemirror-model";
import type { Command, EditorState, Transaction } from "prosemirror-state";
import { NodeSelection, Plugin, Selection, TextSelection } from "prosemirror-state";
import { findWrapping, liftTarget } from "prosemirror-transform";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { schema } from "./markdown-schema";

/**
 * Mapping of positions, as taken by the selections
 */
type Mappable = Parameters<Selection["map"]>[1];

/**
 * Return whether a node is a table
 */
function isTable(node: Node | null | undefined) {
    return node?.type.spec.tableRole === "table";
}

/**
 * Return whether a node is a block with a gap before and after it, where the cursor can be placed
 * to write around it: a table, a code block, a block of raw HTML or a horizontal rule
 */
function isGapBlock(node: Node | null | undefined) {
    return isTable(node) || node?.type.spec.code === true || isLeafBlock(node);
}

/**
 * Return whether a node is a block without content, like a horizontal rule, which the cursor
 * crosses from one gap to the other
 */
function isLeafBlock(node: Node | null | undefined): node is Node {
    return node?.isBlock === true && node.isLeaf;
}

/**
 * Side of a block gap: `before` the block after it, or `after` the block before it
 *
 * Between two blocks the position is the same for both sides, which tell the block of the gap
 */
export type BlockGapSide = "before" | "after";

/**
 * Return whether a position has a block with gaps on a side, or on any side when none is given
 */
function hasBlock($pos: ResolvedPos, side?: BlockGapSide) {
    if ($pos.parent.isTextblock) {
        return false;
    }
    const before = isGapBlock($pos.nodeBefore);
    const after = isGapBlock($pos.nodeAfter);
    return side === "before" ? after : side === "after" ? before : before || after;
}

/**
 * Get a block gap at a position, on the given side if there is a block there, or on the other one
 */
function gapAt($pos: ResolvedPos, side?: BlockGapSide): Selection {
    if (side && hasBlock($pos, side)) {
        return new BlockGap($pos, side);
    }
    return hasBlock($pos) ? new BlockGap($pos) : Selection.near($pos);
}

/**
 * Cursor right before or right after a block, drawn as tall as the block
 *
 * Backspace after the block and Delete before it remove the block
 */
export class BlockGap extends Selection {
    /**
     * Side of the block of the gap
     */
    readonly side: BlockGapSide;

    /**
     * @param side Side of the gap, after the block before it by default
     */
    constructor($pos: ResolvedPos, side?: BlockGapSide) {
        super($pos, $pos);
        this.side = side ?? (isGapBlock($pos.nodeBefore) ? "after" : "before");
    }

    /**
     * Return whether a position is next to a block with gaps
     */
    static valid($pos: ResolvedPos) {
        return hasBlock($pos);
    }

    /**
     * Block of the gap, with its position
     */
    get block(): { node: Node; pos: number } {
        const { $head } = this;
        return this.side === "after" ? { node: $head.nodeBefore as Node, pos: $head.pos - ($head.nodeBefore as Node).nodeSize } : { node: $head.nodeAfter as Node, pos: $head.pos };
    }

    map(doc: Node, mapping: Mappable): Selection {
        return gapAt(doc.resolve(mapping.map(this.head)), this.side);
    }

    content() {
        return Slice.empty;
    }

    eq(other: Selection): boolean {
        return other instanceof BlockGap && other.head === this.head && other.side === this.side;
    }

    toJSON() {
        return { type: "blockgap", pos: this.head, side: this.side };
    }

    static fromJSON(doc: Node, json: { pos: number; side?: BlockGapSide }) {
        return new BlockGap(doc.resolve(json.pos), json.side);
    }

    getBookmark() {
        return new BlockGapBookmark(this.head, this.side);
    }
}

// The cursor is drawn by the block, not by the browser
BlockGap.prototype.visible = false;

Selection.jsonID("blockgap", BlockGap);

/**
 * Keeps the position of a block gap in the history
 */
class BlockGapBookmark {
    readonly pos: number;

    readonly side: BlockGapSide;

    constructor(pos: number, side: BlockGapSide) {
        this.pos = pos;
        this.side = side;
    }

    map(mapping: Mappable) {
        return new BlockGapBookmark(mapping.map(this.pos), this.side);
    }

    resolve(doc: Node) {
        return gapAt(doc.resolve(this.pos), this.side);
    }
}

/**
 * Remove the block at a position, placing the cursor before or after where it was
 */
export function removeBlock(tr: Transaction, pos: number, block: Node, direction: -1 | 1) {
    tr.delete(pos, pos + block.nodeSize);
    const $pos = tr.doc.resolve(Math.min(pos, tr.doc.content.size));
    return tr.setSelection(BlockGap.valid($pos) ? new BlockGap($pos) : Selection.near($pos, direction)).scrollIntoView();
}

/**
 * Get the cursor of the selection if it is at the start (`-1`) or at the end (`1`) of a textblock
 */
function cursorAtEdge(state: EditorState, direction: -1 | 1) {
    const { $cursor } = state.selection as TextSelection;
    if (!$cursor) {
        return null;
    }
    return (direction < 0 ? $cursor.parentOffset === 0 : $cursor.parentOffset === $cursor.parent.content.size) ? $cursor : null;
}

/**
 * Move to a block gap, or remove the block next to it
 *
 * - With the cursor in the gap on the side of the direction of the block, the block is removed
 * - With the cursor in the gap on the other side, the cursor leaves the gap
 * - With the cursor at the edge of a textblock next to a block, the cursor moves to the gap, and an
 *   empty textblock is removed
 *
 * @param direction `-1` for Backspace, `1` for Delete
 */
function deleteTowardsBlock(direction: -1 | 1): Command {
    return (state, dispatch) => {
        const { selection } = state;

        if (selection instanceof BlockGap) {
            const { $head } = selection;
            const block = direction < 0 ? $head.nodeBefore : $head.nodeAfter;

            if (block && isGapBlock(block)) {
                dispatch?.(removeBlock(state.tr, direction < 0 ? $head.pos - block.nodeSize : $head.pos, block, direction));
                return true;
            }

            const target = Selection.findFrom($head, direction, true);
            if (target) {
                dispatch?.(state.tr.setSelection(target).scrollIntoView());
            }
            return true;
        }

        const $cursor = cursorAtEdge(state, direction);

        if (!$cursor) {
            return false;
        }

        const before = $cursor.before();
        const after = $cursor.after();
        const $edge = state.doc.resolve(direction < 0 ? before : after);

        if (!isGapBlock(direction < 0 ? $edge.nodeBefore : $edge.nodeAfter)) {
            return false;
        }

        if (dispatch) {
            const tr = state.tr;
            let gap = $edge.pos;

            if ($cursor.parent.content.size === 0) {
                tr.delete(before, after);
                gap = before;
            }

            dispatch(tr.setSelection(new BlockGap(tr.doc.resolve(gap), direction < 0 ? "after" : "before")).scrollIntoView());
        }

        return true;
    };
}

/**
 * Move the cursor across a block gap with the arrows
 *
 * The gap is reached from the textblocks next to the block, from the edges of the code blocks and
 * of the blocks of raw HTML, and from the first and last cells of the tables. The cursor crosses
 * the horizontal rules from one gap to the other
 *
 * @param direction `-1` for left and up, `1` for right and down
 * @param vertical  Whether the arrow is up or down, which reach the gap only from inside it
 */
function arrow(direction: -1 | 1, vertical = false): Command {
    return (state, dispatch) => {
        const { selection } = state;

        if (selection instanceof BlockGap) {
            const { $head, side } = selection;
            const next = direction > 0 ? $head.nodeAfter : $head.nodeBefore;

            // The cursor crosses a horizontal rule to its other gap
            if (!vertical && isLeafBlock(next) && (side === "before") === direction > 0) {
                const pos = $head.pos + direction * next.nodeSize;
                dispatch?.(state.tr.setSelection(new BlockGap(state.doc.resolve(pos), direction > 0 ? "after" : "before")).scrollIntoView());
                return true;
            }

            // Between two blocks, the cursor goes from one block to the other first
            if (side === "after" && direction > 0 && isGapBlock($head.nodeAfter)) {
                dispatch?.(state.tr.setSelection(new BlockGap($head, "before")).scrollIntoView());
                return true;
            }
            if (side === "before" && direction < 0 && isGapBlock($head.nodeBefore)) {
                dispatch?.(state.tr.setSelection(new BlockGap($head, "after")).scrollIntoView());
                return true;
            }

            // Entering a block, the cursor goes to its first or last textblock
            const target = Selection.findFrom($head, direction, true);
            if (target) {
                dispatch?.(state.tr.setSelection(target).scrollIntoView());
            }
            return true;
        }

        if (vertical) {
            return false;
        }

        const $cursor = cursorAtEdge(state, direction);

        if (!$cursor) {
            return false;
        }

        // The edge of a code block or of a block of raw HTML
        if (isGapBlock($cursor.parent)) {
            const pos = direction < 0 ? $cursor.before() : $cursor.after();
            dispatch?.(state.tr.setSelection(new BlockGap(state.doc.resolve(pos), direction < 0 ? "before" : "after")).scrollIntoView());
            return true;
        }

        // The textblock next to a block
        const $edge = state.doc.resolve(direction < 0 ? $cursor.before() : $cursor.after());
        if (isGapBlock(direction < 0 ? $edge.nodeBefore : $edge.nodeAfter)) {
            dispatch?.(state.tr.setSelection(new BlockGap($edge, direction < 0 ? "after" : "before")).scrollIntoView());
            return true;
        }

        // The first or the last cell of a table
        if ($cursor.depth >= 3 && isTable($cursor.node(-3))) {
            const table = $cursor.node(-3);
            const row = $cursor.node(-2);
            const first = $cursor.index(-3) === 0 && $cursor.index(-2) === 0;
            const last = $cursor.index(-3) === table.childCount - 1 && $cursor.index(-2) === row.childCount - 1;

            if ((direction < 0 && first) || (direction > 0 && last)) {
                const pos = direction < 0 ? $cursor.before(-3) : $cursor.after(-3);
                dispatch?.(state.tr.setSelection(new BlockGap(state.doc.resolve(pos), direction < 0 ? "before" : "after")).scrollIntoView());
                return true;
            }
        }

        return false;
    };
}

/**
 * Add an empty paragraph at a block gap: before the block the cursor stays in the gap, after the
 * block it moves to the paragraph, also between two blocks
 */
const splitAtGap: Command = (state, dispatch) => {
    const { selection } = state;

    if (!(selection instanceof BlockGap)) {
        return false;
    }

    if (dispatch) {
        const paragraph = state.schema.nodes.paragraph.create();
        const pos = selection.head;
        const tr = state.tr.insert(pos, paragraph);

        if (selection.side === "before") {
            tr.setSelection(new BlockGap(tr.doc.resolve(pos + paragraph.nodeSize), "before"));
        } else {
            tr.setSelection(TextSelection.create(tr.doc, pos + 1));
        }

        dispatch(tr.scrollIntoView());
    }

    return true;
};

/**
 * Write a text at a block gap, in a new paragraph on the side of the gap
 */
function insertTextAtGap(view: EditorView, text: string) {
    const { selection } = view.state;

    if (!(selection instanceof BlockGap)) {
        return false;
    }

    const pos = selection.head;
    const paragraph = view.state.schema.nodes.paragraph.create(null, view.state.schema.text(text));
    const tr = view.state.tr.insert(pos, paragraph);
    view.dispatch(tr.setSelection(TextSelection.create(tr.doc, pos + 1 + text.length)).scrollIntoView());
    return true;
}

/**
 * Get the keys moving to the block gaps and removing the blocks from them
 */
export function buildBlockGapKeymap(): Record<string, Command> {
    return {
        Backspace: deleteTowardsBlock(-1),
        Delete: deleteTowardsBlock(1),
        ArrowLeft: arrow(-1),
        ArrowRight: arrow(1),
        ArrowUp: arrow(-1, true),
        ArrowDown: arrow(1, true),
        Enter: splitAtGap,
    };
}

/**
 * Get the block gap after the last block of the document, also at the end of a quote or a list, if
 * it has one and a point is below it, where the browser would place the cursor in the block
 */
function gapBelowEnd(view: EditorView, y: number): { pos: number; side: BlockGapSide } | null {
    let parent = view.state.doc;
    let end = parent.content.size;

    // The end of the content of the last block holding other blocks
    while (parent.lastChild && !isGapBlock(parent.lastChild) && !parent.lastChild.isTextblock && !parent.lastChild.isLeaf) {
        parent = parent.lastChild;
        end--;
    }

    const block = parent.lastChild;
    const rect = block && isGapBlock(block) ? (view.nodeDOM(end - block.nodeSize) as HTMLElement | null)?.getBoundingClientRect() : null;

    return rect && y > rect.bottom ? { pos: end, side: "after" } : null;
}

/**
 * Get the block gap at a point beside a block, on a horizontal rule, on the side of its half where
 * it is clicked, or below the last block, if any
 */
function gapAtCoords(view: EditorView, x: number, y: number) {
    // The callback assigns it, which the type narrowing does not see
    let gap = gapBelowEnd(view, y);

    view.state.doc.descendants((node, pos) => {
        if (gap !== null) {
            return false;
        }

        if (!isGapBlock(node)) {
            return !node.isTextblock;
        }

        const rect = (view.nodeDOM(pos) as HTMLElement | null)?.getBoundingClientRect();

        if (rect && y >= rect.top && y <= rect.bottom) {
            const middle = rect.left + rect.width / 2;
            if (x < rect.left || (isLeafBlock(node) && x <= rect.right && x < middle)) {
                gap = { pos, side: "before" };
            } else if (x > rect.right || isLeafBlock(node)) {
                gap = { pos: pos + node.nodeSize, side: "after" };
            }
        }

        return false;
    });

    return gap;
}

/**
 * Get the plugin drawing the block gaps, placing them where the editor is clicked beside a block or
 * on a horizontal rule, and in place of the selection of the horizontal rules
 */
export function blockGap() {
    return new Plugin({
        // The horizontal rules selected, like moving up and down to them, get the cursor in the gap
        // on the side the cursor comes from
        appendTransaction(_transactions, oldState, newState) {
            const { selection } = newState;

            if (!(selection instanceof NodeSelection) || !isLeafBlock(selection.node) || !BlockGap.valid(selection.$from)) {
                return null;
            }

            const side = oldState.selection.head <= selection.from ? "before" : "after";
            const pos = side === "before" ? selection.from : selection.to;
            return newState.tr.setSelection(new BlockGap(newState.doc.resolve(pos), side));
        },

        props: {
            decorations(state) {
                const { selection } = state;

                if (!(selection instanceof BlockGap)) {
                    return null;
                }

                const { node, pos } = selection.block;
                const decoration = Decoration.node(pos, pos + node.nodeSize, { class: `editor-gap-${selection.side}` });

                return DecorationSet.create(state.doc, [decoration]);
            },

            handleTextInput(view, _from, _to, text) {
                return insertTextAtGap(view, text);
            },

            handleDOMEvents: {
                // The text typed in a gap is written before the browser changes the document,
                // which has no place for it there
                beforeinput(view, event) {
                    const { inputType, data, isComposing } = event as InputEvent;

                    if (inputType !== "insertText" || !data || isComposing || !insertTextAtGap(view, data)) {
                        return false;
                    }

                    event.preventDefault();
                    return true;
                },

                mousedown(view, event) {
                    if (event.button !== 0 || !view.editable) {
                        return false;
                    }

                    const gap = gapAtCoords(view, event.clientX, event.clientY);

                    if (gap === null) {
                        return false;
                    }

                    event.preventDefault();
                    view.focus();
                    view.dispatch(view.state.tr.setSelection(new BlockGap(view.state.doc.resolve(gap.pos), gap.side)));
                    return true;
                },
            },
        },
    });
}

/**
 * Change the structure around the block of the cursor before or after it, keeping the cursor on
 * the same side of the block
 *
 * @param change Function changing the range of the block, returning whether it can
 */
function changeAroundBlock(change: (tr: Transaction, range: NodeRange) => boolean): Command {
    return (state, dispatch) => {
        const { selection, doc } = state;

        if (!(selection instanceof BlockGap)) {
            return false;
        }

        const { node, pos } = selection.block;
        const range = doc.resolve(pos).blockRange(doc.resolve(pos + node.nodeSize));
        const tr = state.tr;

        if (!range || !change(tr, range)) {
            return false;
        }

        if (dispatch) {
            const start = tr.mapping.map(pos, 1);
            const gap = selection.side === "before" ? start : start + node.nodeSize;
            dispatch(tr.setSelection(new BlockGap(tr.doc.resolve(gap), selection.side)).scrollIntoView());
        }

        return true;
    };
}

/**
 * Run a command for the blocks with the cursor before or after a block, and another one otherwise
 *
 * The other command does not run in the gap, where it would change the blocks around the block
 *
 * @param blockCommand Command for the blocks
 * @param command      Command for the rest, none by default
 */
export function atBlockGap(blockCommand: Command, command?: Command): Command {
    return (state, dispatch, view) => (state.selection instanceof BlockGap ? blockCommand(state, dispatch, view) : (command?.(state, dispatch, view) ?? false));
}

/**
 * Lift the block next to the cursor before or after it out of its parent, like a list item
 *
 * The content of the block, like the cells of a table, cannot be lifted out of it, so only the
 * whole block is
 */
export const liftBlock = changeAroundBlock((tr, range) => {
    const target = liftTarget(range);
    if (target === null) {
        return false;
    }
    tr.lift(range, target);
    return true;
});

/**
 * Wrap the block next to the cursor before or after it in a list
 *
 * A block already in a list item is not wrapped again, like the paragraphs at the start of an item
 *
 * @param listType Type of the list
 */
export function wrapBlockInList(listType: NodeType): Command {
    return changeAroundBlock((tr, range) => {
        const wrapping = range.parent.type === schema.nodes.list_item ? null : findWrapping(range, listType);
        if (!wrapping) {
            return false;
        }
        tr.wrap(range, wrapping);
        return true;
    });
}
