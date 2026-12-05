import markdownit, { type StateCore, type Token } from "markdown-it";
import { schema as baseSchema, defaultMarkdownParser, defaultMarkdownSerializer, MarkdownParser, MarkdownSerializer, type MarkdownSerializerState } from "prosemirror-markdown";
import type { MarkSpec, Node, NodeSpec } from "prosemirror-model";
import { Schema } from "prosemirror-model";
import { tableNodes } from "prosemirror-tables";

/**
 * Alignment of a table column, as in the delimiter row of a GFM table
 */
export type Alignment = "left" | "center" | "right" | null;

/**
 * Make the lists created in the editor tight, without blank lines between their items, as the
 * parser does with all the lists
 */
function tightByDefault(spec: NodeSpec): NodeSpec {
    return { ...spec, attrs: { ...spec.attrs, tight: { default: true } } };
}

/**
 * Expression matching the HTML tags, comments, processing instructions, declarations and CDATA
 * sections that markdown-it reads as inline raw HTML
 */
const HTML_TAG = (() => {
    const attribute = "(?:\\s+[a-zA-Z_:][a-zA-Z0-9:._-]*(?:\\s*=\\s*(?:[^\"'=<>`\\x00-\\x20]+|'[^']*'|\"[^\"]*\"))?)";
    const openTag = `<[A-Za-z][A-Za-z0-9\\-]*${attribute}*\\s*\\/?>`;
    const closeTag = "<\\/[A-Za-z][A-Za-z0-9\\-]*\\s*>";
    const comment = "<!---?>|<!--(?:[^-]|-[^-]|--[^>])*-->";
    const processing = "<[?][\\s\\S]*?[?]>";
    const declaration = "<![A-Za-z][^>]*>";
    const cdata = "<!\\[CDATA\\[[\\s\\S]*?\\]\\]>";
    return new RegExp(`${openTag}|${closeTag}|${comment}|${processing}|${declaration}|${cdata}`, "g");
})();

/**
 * Find where the HTML tags start in a text
 */
function findHtmlTags(text: string) {
    return Array.from(text.matchAll(HTML_TAG), (match) => match.index);
}

/**
 * Quotes keep the first line of the callouts, like `[!NOTE] Title`, to write it back as it is,
 * while the editor shows them as quotes
 */
const blockquote: NodeSpec = {
    ...baseSchema.spec.nodes.get("blockquote"),
    attrs: { callout: { default: null } },
    parseDOM: [{ tag: "blockquote", getAttrs: (dom) => ({ callout: dom.getAttribute("data-callout") }) }],
    toDOM: (node) => ["blockquote", { "data-callout": node.attrs.callout }, 0],
};

/**
 * Block of raw HTML, which the editor shows as source without rendering it and writes back as it
 * is, as its text is not Markdown
 */
const htmlBlock: NodeSpec = {
    content: "text*",
    marks: "",
    group: "block",
    code: true,
    defining: true,
    parseDOM: [{ tag: "div.editor-html", preserveWhitespace: "full" }],
    toDOM: () => ["div", { class: "editor-html" }, 0],
};

/**
 * Inline raw HTML, a tag shown as source and written back as it is, unlike the text without the
 * mark that looks like HTML, which is escaped
 */
const html: MarkSpec = {
    inclusive: false,
    code: true,
    parseDOM: [{ tag: "span.editor-html" }],
    toDOM: () => ["span", { class: "editor-html" }, 0],
};

const nodes = baseSchema.spec.nodes
    .update("blockquote", blockquote)
    .update("bullet_list", tightByDefault(baseSchema.spec.nodes.get("bullet_list") as NodeSpec))
    .update("ordered_list", tightByDefault(baseSchema.spec.nodes.get("ordered_list") as NodeSpec));

/**
 * Schema of the Markdown editor: CommonMark with GFM tables, callouts and raw HTML
 *
 * The cells hold a single paragraph, as GFM tables have only inline content
 */
export const schema = new Schema({
    nodes: nodes.addToEnd("html_block", htmlBlock).append(
        tableNodes({
            tableGroup: "block",
            cellContent: "paragraph",
            cellAttributes: {
                align: {
                    default: null,
                    getFromDOM: (dom) => (dom.style.textAlign as Alignment) || null,
                    setDOMAttr: (value, attrs) => {
                        if (value) {
                            attrs.style = `${attrs.style ?? ""}text-align: ${value};`;
                        }
                    },
                },
            },
        }),
    ),
    // The text typed at the boundaries of inline code is out of it, unless the cursor is moved in
    // it, and the raw HTML is the innermost mark, as it is not escaped
    marks: baseSchema.spec.marks.update("code", { ...baseSchema.spec.marks.get("code"), inclusive: false }).addToEnd("html", html),
});

// The raw HTML is parsed to keep it as it is
const tokenizer = markdownit("commonmark", { html: true }).enable("table");

// The inline raw HTML is text with a mark
tokenizer.core.ruler.after("inline", "html_inline_mark", (state: StateCore) => {
    for (const token of state.tokens) {
        token.children &&= token.children.flatMap((child) => {
            if (child.type !== "html_inline") {
                return [child];
            }
            const text = new state.Token("text", "", 0);
            text.content = child.content;
            return [new state.Token("html_open", "", 1), text, new state.Token("html_close", "", -1)];
        });
    }
});

/**
 * Return whether a text is read as a single inline HTML tag, like `<kbd>` or `</kbd>`
 */
export function isHtmlTag(text: string) {
    // The tag is the text with the mark of the raw HTML
    const children = tokenizer.parseInline(text, {})[0]?.children ?? [];
    return children.length === 3 && children[0].type === "html_open" && children[1].content === text;
}

/**
 * Return whether a line starting with a text is read as a block of raw HTML, like `<div`
 */
function startsHtmlBlock(text: string) {
    return text.startsWith("<") && tokenizer.parse(text, {})[0]?.type === "html_block";
}

/**
 * First line of the quotes that are callouts, with their type and an optional title
 */
const CALLOUT_LINE = /^\[![a-zA-Z]*\](?:[ \t]+.*)?$/;

// The first line of the callouts is taken from their content, which would join it to the next line
// escaping its brackets, and kept by their quote
tokenizer.core.ruler.after("block", "callout", (state: StateCore) => {
    const { tokens } = state;

    for (let index = 0; index < tokens.length - 2; index++) {
        const [quote, paragraph, inline] = tokens.slice(index, index + 3);

        if (quote.type !== "blockquote_open" || paragraph.type !== "paragraph_open" || inline.type !== "inline") {
            continue;
        }

        const [line, ...lines] = inline.content.split("\n");

        if (!CALLOUT_LINE.test(line.trimEnd())) {
            continue;
        }

        quote.meta = { callout: line.trimEnd() };

        if (lines.length > 0) {
            inline.content = lines.join("\n");
        } else {
            // The paragraph had only the first line
            tokens.splice(index + 1, 3);
        }
    }
});

// The content of the cells is wrapped in a paragraph, as the schema requires
tokenizer.core.ruler.push("table_cell_paragraph", (state: StateCore) => {
    const tokens: Token[] = [];

    for (const token of state.tokens) {
        const inCell = tokens.length > 0 && /^t[hd]_open$/.test(tokens[tokens.length - 1].type);

        if (inCell && token.type === "inline") {
            tokens.push(new state.Token("paragraph_open", "p", 1), token, new state.Token("paragraph_close", "p", -1));
        } else if (/^t[hd]_close$/.test(token.type) && /^t[hd]_open$/.test(tokens[tokens.length - 1].type)) {
            // Empty cells get an empty paragraph too
            tokens.push(new state.Token("paragraph_open", "p", 1), new state.Token("paragraph_close", "p", -1), token);
        } else {
            tokens.push(token);
        }
    }

    state.tokens = tokens;
});

/**
 * Get the alignment of a cell from the style markdown-it gives it
 */
function getAlignment(token: Token) {
    return { align: (token.attrGet("style")?.match(/text-align:\s*(left|center|right)/)?.[1] as Alignment) ?? null };
}

export const markdownParser = new MarkdownParser(schema, tokenizer, {
    ...defaultMarkdownParser.tokens,
    blockquote: { block: "blockquote", getAttrs: (token) => ({ callout: token.meta?.callout ?? null }) },
    html_block: { block: "html_block", noCloseToken: true },
    html: { mark: "html" },
    table: { block: "table" },
    thead: { ignore: true },
    tbody: { ignore: true },
    tr: { block: "table_row" },
    th: { block: "table_header", getAttrs: getAlignment },
    td: { block: "table_cell", getAttrs: getAlignment },
    // The lists are always tight, also the loose ones of the Markdown
    bullet_list: { block: "bullet_list", getAttrs: () => ({ tight: true }) },
    ordered_list: { block: "ordered_list", getAttrs: (token) => ({ order: Number(token.attrGet("start")) || 1, tight: true }) },
});

/**
 * Characters taking two columns in monospaced fonts: wide East Asian characters and emoji
 */
const wideCharacters = /\p{Extended_Pictographic}|[\u1100-\u115F\u2E80-\uA4CF\uAC00-\uD7A3\uF900-\uFAFF\uFE30-\uFE4F\uFF00-\uFF60\uFFE0-\uFFE6]/u;

/**
 * Characters taking no columns: combining marks, joiners and variation selectors
 */
const zeroWidthCharacters = /\p{M}|\u200D|[\uFE00-\uFE0F]/u;

/**
 * Get the width of a text in a monospaced font, to align the columns of the tables
 */
function textWidth(text: string) {
    let width = 0;
    for (const character of text) {
        width += zeroWidthCharacters.test(character) ? 0 : wideCharacters.test(character) ? 2 : 1;
    }
    return width;
}

/**
 * Pad the text of a cell to the width of its column, on the sides given by the alignment
 */
function padCell(text: string, width: number, align: Alignment) {
    const padding = width - textWidth(text);
    const before = align === "right" ? padding : align === "center" ? Math.floor(padding / 2) : 0;
    return `${" ".repeat(before)}${text}${" ".repeat(padding - before)}`;
}

/**
 * Get the delimiter of a column with its alignment
 */
function delimiter(width: number, align: Alignment) {
    const start = align === "left" || align === "center" ? ":" : "-";
    const end = align === "right" || align === "center" ? ":" : "-";
    return `${start}${"-".repeat(width - 2)}${end}`;
}

/**
 * Serialize the content of a cell on a single line, escaping the pipes
 */
function serializeCell(cell: Node) {
    return markdownSerializer.serialize(cell).replace(/\\?\n/g, " ").replace(/\|/g, "\\|").trim();
}

/**
 * Return whether a list follows an odd number of lists of its type, which it is told apart from by
 * an alternate marker, as Markdown would join consecutive lists with the same marker
 */
function followsSameList(node: Node, parent: Node, index: number) {
    let count = 0;
    for (let i = index - 1; i >= 0 && parent.child(i).type === node.type; i--) {
        count++;
    }
    return count % 2 === 1;
}

/**
 * Close the list before a list of the same type with a single blank line, instead of the two that
 * the default serializer leaves, as the alternate markers already tell the lists apart
 */
function separateFromSameList(state: MarkdownSerializerState, node: Node, parent: Node, index: number) {
    if (index > 0 && parent.child(index - 1).type === node.type) {
        // Writing closes the previous block
        state.write("");
    }
}

/**
 * Serializer of the nodes written by the serializer of the table
 */
function writtenByTable() {
    // Rows and cells are written with their table
}

export const markdownSerializer = new MarkdownSerializer(
    {
        ...defaultMarkdownSerializer.nodes,
        paragraph(state, node) {
            // Empty paragraphs write no inline content, which would close the previous block and
            // leave an additional blank line
            if (node.content.size > 0) {
                state.renderInline(node);
            }
            state.closeBlock(node);
        },
        blockquote(state, node) {
            state.wrapBlock("> ", null, node, () => {
                if (node.attrs.callout) {
                    state.text(node.attrs.callout, false);
                    // The callouts with only their first line have an empty paragraph, as quotes
                    // cannot be empty, which writes nothing
                    const empty = node.childCount === 1 && node.child(0).isTextblock && node.child(0).content.size === 0;
                    if (!empty) {
                        state.ensureNewLine();
                    }
                }
                state.renderContent(node);
            });
        },
        html_block(state, node) {
            state.text(node.textContent, false);
            state.closeBlock(node);
        },
        text(state, node, parent, index) {
            const text = node.text ?? "";

            // The text of the autolinks is not escaped, as the default serializer does
            if ((state as unknown as { inAutolink?: boolean }).inAutolink) {
                state.text(text, false);
                return;
            }

            // The text that would be read as HTML is escaped, as the raw HTML has its own mark: the
            // tags, and the beginning of a block of raw HTML at the beginning of a line
            const atLineStart = index === 0 || parent.child(index - 1).type === schema.nodes.hard_break;
            const escaped = new Set(findHtmlTags(text));
            if (atLineStart && startsHtmlBlock(text)) {
                escaped.add(0);
            }

            let last = 0;
            for (const position of [...escaped].sort((a, b) => a - b)) {
                if (position > last) {
                    state.text(text.slice(last, position), true);
                }
                state.text("\\<", false);
                last = position + 1;
            }
            if (last < text.length) {
                state.text(text.slice(last), true);
            }
        },
        bullet_list(state, node, parent, index) {
            separateFromSameList(state, node, parent, index);
            const bullet = followsSameList(node, parent, index) ? "-" : "*";
            state.renderList(node, "  ", () => `${bullet} `);
        },
        ordered_list(state, node, parent, index) {
            separateFromSameList(state, node, parent, index);
            const delimiter = followsSameList(node, parent, index) ? ")" : ".";
            const start: number = node.attrs.order ?? 1;
            const width = String(start + node.childCount - 1).length;
            state.renderList(node, " ".repeat(width + 2), (i) => `${String(start + i).padStart(width)}${delimiter} `);
        },
        table(state, node) {
            const rows: string[][] = [];

            node.forEach((row) => {
                const cells: string[] = [];
                row.forEach((cell) => {
                    cells.push(serializeCell(cell));
                });
                rows.push(cells);
            });

            const header = node.firstChild as Node;
            const columns = Math.max(...rows.map((cells) => cells.length));
            const alignments: Alignment[] = [];
            const widths: number[] = [];

            for (let column = 0; column < columns; column++) {
                alignments.push(header.maybeChild(column)?.attrs.align ?? null);
                // Delimiters have at least three characters
                widths.push(Math.max(3, ...rows.map((cells) => textWidth(cells[column] ?? ""))));
            }

            // The columns are aligned also in the Markdown
            const line = (cells: string[]) => `| ${cells.join(" | ")} |`;
            const lines = rows.map((cells) => line(widths.map((width, column) => padCell(cells[column] ?? "", width, alignments[column]))));
            lines.splice(1, 0, line(widths.map((width, column) => delimiter(width, alignments[column]))));

            for (const [index, line] of lines.entries()) {
                if (index > 0) {
                    state.ensureNewLine();
                }
                state.write(line);
            }

            state.closeBlock(node);
        },
        table_row: writtenByTable,
        table_header: writtenByTable,
        table_cell: writtenByTable,
    },
    { ...defaultMarkdownSerializer.marks, html: { open: "", close: "", escape: false } },
);
