import { isHistoryTransaction } from "prosemirror-history";
import type { Node } from "prosemirror-model";
import type { Command, Transaction } from "prosemirror-state";
import { Plugin, Selection, TextSelection } from "prosemirror-state";
import { AddMarkStep, RemoveMarkStep } from "prosemirror-transform";
import { markdownParser, markdownSerializer, schema } from "./markdown-schema";

/**
 * Get the Markdown of a paragraph, or of its content up to an offset
 */
function getParagraphSource(paragraph: Node, offset = paragraph.content.size) {
    return markdownSerializer.serialize(schema.node("doc", null, [paragraph.cut(0, offset)]));
}

/**
 * Return whether the Markdown of a block of raw HTML is still read as a single block of raw HTML
 * with all of it, leaving out the new lines at its end, which are being typed
 */
function isWholeHtmlBlock(text: string) {
    const doc = markdownParser.parse(text);
    const trim = (value: string) => value.replace(/\n+$/, "");
    return doc.childCount === 1 && doc.child(0).type === schema.nodes.html_block && trim(doc.child(0).textContent) === trim(text);
}

/**
 * Get the ranges of a document changed by some transactions
 */
function getChangedRanges(transactions: readonly Transaction[]) {
    let ranges: [number, number][] = [];

    for (const tr of transactions) {
        for (const step of tr.steps) {
            const map = step.getMap();
            const changed: [number, number][] = [];
            map.forEach((_oldStart, _oldEnd, newStart, newEnd) => {
                changed.push([newStart, newEnd]);
            });
            // The steps of the marks change no positions, but the text between them
            if (step instanceof AddMarkStep || step instanceof RemoveMarkStep) {
                changed.push([step.from, step.to]);
            }
            ranges = [...ranges.map(([from, to]): [number, number] => [map.map(from, -1), map.map(to, 1)]), ...changed];
        }
    }

    return ranges;
}

/**
 * Get the positions of the paragraphs and of the blocks of raw HTML in some ranges of a document,
 * from the last
 */
function getBlocksInRanges(doc: Node, ranges: [number, number][]) {
    const positions = new Set<number>();

    for (const [from, to] of ranges) {
        doc.nodesBetween(Math.min(from, doc.content.size), Math.min(to, doc.content.size), (node, pos) => {
            if (node.type === schema.nodes.paragraph || node.type === schema.nodes.html_block) {
                positions.add(pos);
            }
            return !node.isTextblock;
        });
    }

    return [...positions].sort((a, b) => b - a);
}

/**
 * Make a paragraph read as raw HTML a block of raw HTML with its Markdown, keeping the cursor in
 * its place
 */
function convertParagraph(tr: Transaction, pos: number, paragraph: Node) {
    const $pos = tr.doc.resolve(pos);
    const { html_block } = schema.nodes;

    // In the cells, which have only inline content, the HTML is inline
    if (!$pos.parent.canReplaceWith($pos.index(), $pos.index() + 1, html_block)) {
        return;
    }

    const source = getParagraphSource(paragraph);
    const blocks = markdownParser.parse(source);

    if (blocks.firstChild?.type !== html_block) {
        return;
    }

    const { head } = tr.selection;
    const inside = head > pos && head < pos + paragraph.nodeSize;
    const offset = inside ? Math.min(getParagraphSource(paragraph, head - pos - 1).length, source.length) : 0;

    tr.replaceWith(pos, pos + paragraph.nodeSize, html_block.create(null, source ? schema.text(source) : null));

    if (inside) {
        tr.setSelection(TextSelection.create(tr.doc, pos + 1 + offset));
    }
}

/**
 * Replace a block of raw HTML no longer read as such, or only in part, with the blocks it is read
 * as, keeping the cursor near its place
 */
function convertHtmlBlock(tr: Transaction, pos: number, block: Node) {
    const text = block.textContent;

    if (isWholeHtmlBlock(text)) {
        return;
    }

    const { head } = tr.selection;
    const inside = head > pos && head < pos + block.nodeSize;
    const content = markdownParser.parse(text).content;

    tr.replaceWith(pos, pos + block.nodeSize, content);

    if (inside) {
        const target = Math.min(head, pos + content.size - 1);
        tr.setSelection(Selection.near(tr.doc.resolve(target)));
    }
}

/**
 * Get the plugin keeping the blocks of the editor as the Markdown is read: the paragraphs read as
 * raw HTML, like `<div>A**b**</div>` once the tag is marked as HTML, become blocks of raw HTML,
 * without Markdown in them, and the blocks of raw HTML no longer read as such become the blocks
 * they are read as
 *
 * Only the blocks changed by the transactions are checked. The conversions are part of the change
 * of the transactions in the history, so that undoing the marking of a tag undoes them too
 */
export function htmlBlocks() {
    return new Plugin({
        appendTransaction(transactions, _oldState, newState) {
            // Undoing a conversion leaves the blocks as they were before it
            if (!transactions.some((tr) => tr.docChanged) || transactions.some(isHistoryTransaction)) {
                return null;
            }

            const tr = newState.tr;

            for (const pos of getBlocksInRanges(newState.doc, getChangedRanges(transactions))) {
                const node = tr.doc.nodeAt(pos);
                if (node?.type === schema.nodes.paragraph) {
                    convertParagraph(tr, pos, node);
                } else if (node?.type === schema.nodes.html_block) {
                    convertHtmlBlock(tr, pos, node);
                }
            }

            return tr.docChanged ? tr : null;
        },
    });
}

/**
 * Leave a block of raw HTML ending at a blank line, like the ones starting with `<div>`, when
 * Enter is pressed on an empty line at its end, continuing with a paragraph
 */
export const exitHtmlBlock: Command = (state, dispatch) => {
    const { $from, empty } = state.selection;
    const block = $from.parent;

    if (!empty || block.type !== schema.nodes.html_block || $from.parentOffset !== block.content.size) {
        return false;
    }

    const text = block.textContent;

    // A blank line after the text ends the block if what follows it is read as another block
    if (!text.endsWith("\n") || markdownParser.parse(`${text}\nfoo`).childCount < 2) {
        return false;
    }

    if (dispatch) {
        const after = $from.after();
        const tr = state.tr.delete($from.pos - 1, $from.pos);
        const pos = tr.mapping.map(after);
        tr.insert(pos, schema.nodes.paragraph.create());
        dispatch(tr.setSelection(TextSelection.create(tr.doc, pos + 1)).scrollIntoView());
    }

    return true;
};
