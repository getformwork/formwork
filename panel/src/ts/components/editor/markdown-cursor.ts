import type { Node } from "prosemirror-model";
import { EditorState, Selection, TextSelection } from "prosemirror-state";
import { markdownParser, markdownSerializer } from "./markdown-schema";

/**
 * Character marking the cursor while the document is converted, which the Markdown leaves as it is
 */
const MARKER = "";

/**
 * Maximum length of the text before the cursor looked for in the Markdown when it is written
 * differently from the serialized document
 */
const MAX_CONTEXT = 40;

/**
 * Number of lines before the cursor where it is looked for when it cannot be placed on its line
 */
const MAX_LINES_BACK = 5;

/**
 * Find the end of the text before the cursor in the Markdown, at the occurrence nearest to where
 * the cursor would be in proportion, using less and less of the text until it is found
 *
 * @param before Text before the cursor in the serialized document
 * @param ratio  Position of the cursor in the serialized document, from 0 to 1
 */
function locate(markdown: string, before: string, ratio: number) {
    const expected = Math.round(ratio * markdown.length);

    for (let length = Math.min(MAX_CONTEXT, before.length); length > 0; length = Math.floor(length / 2)) {
        const context = before.slice(-length);
        let best = -1;

        for (let index = markdown.indexOf(context); index >= 0; index = markdown.indexOf(context, index + 1)) {
            const end = index + context.length;
            if (best < 0 || Math.abs(end - expected) < Math.abs(best - expected)) {
                best = end;
            }
        }

        if (best >= 0) {
            return best;
        }
    }

    return Math.min(expected, markdown.length);
}

/**
 * Get the offset in the Markdown of an editor of the cursor of its document
 *
 * The Markdown may be written differently from the serialized document, e.g. when it has not been
 * changed in the editor yet, and the cursor is then placed after the same text before it
 */
export function getMarkdownOffset(state: EditorState, markdown: string) {
    // The marker goes in a text position, also when a table, an image or a horizontal rule is selected
    const $head = state.doc.resolve(state.selection.head);
    const selection = Selection.findFrom($head, -1, true) ?? Selection.findFrom($head, 1, true);

    if (!selection) {
        return 0;
    }

    const serialized = markdownSerializer.serialize(state.tr.insertText(MARKER, selection.head).doc);
    const index = serialized.indexOf(MARKER);

    if (index < 0) {
        return 0;
    }

    const before = serialized.slice(0, index);

    if (before + serialized.slice(index + MARKER.length) === markdown) {
        return index;
    }

    return locate(markdown, before, index / Math.max(serialized.length - MARKER.length, 1));
}

/**
 * Get the position in a document of the marker in the document parsed from the Markdown with the
 * marker at an offset, if the marker is in the text without changing the rest of the document
 */
function findMarker(doc: Node, markdown: string, offset: number) {
    const parsed = markdownParser.parse(markdown.slice(0, offset) + MARKER + markdown.slice(offset));
    let position = -1;

    parsed.descendants((node, pos) => {
        if (position >= 0) {
            return false;
        }
        if (node.isText && node.text?.includes(MARKER)) {
            position = pos + node.text.indexOf(MARKER);
        }
        return true;
    });

    if (position < 0) {
        return -1;
    }

    // The marker must not change the blocks or the marks around it, e.g. splitting `**`
    const unmarked = EditorState.create({ doc: parsed }).tr.delete(position, position + MARKER.length).doc;

    return unmarked.eq(doc) ? position : -1;
}

/**
 * Get the selection of a document at an offset of the Markdown it was parsed from
 *
 * Where the cursor cannot be placed, e.g. in the syntax of a mark or on an empty line, it goes to
 * the end of its line, to its start, or to the end of a line before
 */
export function getSelectionAtOffset(doc: Node, markdown: string, offset: number): Selection {
    const lineStart = markdown.lastIndexOf("\n", Math.max(offset - 1, 0)) + 1;
    const lineEnd = markdown.indexOf("\n", offset) < 0 ? markdown.length : markdown.indexOf("\n", offset);
    const candidates = [Math.min(offset, markdown.length), lineEnd, lineStart];

    // Ends of the lines before, for empty lines and lines that are only syntax
    for (let end = lineStart - 1, lines = 0; end >= 0 && lines < MAX_LINES_BACK; end = markdown.lastIndexOf("\n", end - 1), lines++) {
        candidates.push(end);
    }

    for (const candidate of candidates) {
        const position = findMarker(doc, markdown, candidate);
        if (position >= 0) {
            return TextSelection.create(doc, position);
        }
    }

    return Selection.atStart(doc);
}
