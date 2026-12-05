import assert from "node:assert/strict";
import { describe, test } from "node:test";
import type { Node } from "prosemirror-model";
import { markdownParser, markdownSerializer, schema } from "../../../../src/ts/components/editor/markdown-schema";

/**
 * Parse Markdown and serialize it back
 */
const roundTrip = (markdown: string) => markdownSerializer.serialize(markdownParser.parse(markdown));

/**
 * Get the first table of a document
 */
function firstTable(doc: Node) {
    let table: Node | undefined;
    doc.descendants((node) => {
        table ??= node.type === schema.nodes.table ? node : undefined;
        return !table;
    });
    return table as Node;
}

describe("Markdown Schema", () => {
    describe("parser", () => {
        test("parses the first row of a table as its header", () => {
            const table = firstTable(markdownParser.parse("| foo | bar |\n| --- | --- |\n| baz | qux |"));
            assert.deepEqual(
                Array.from({ length: table.childCount }, (_, index) => {
                    const row = table.child(index);
                    return Array.from({ length: row.childCount }, (_, cell) => `${row.child(cell).type.name}:${row.child(cell).textContent}`);
                }),
                [
                    ["table_header:foo", "table_header:bar"],
                    ["table_cell:baz", "table_cell:qux"],
                ],
            );
        });

        test("wraps the content of the cells in a paragraph", () => {
            const table = firstTable(markdownParser.parse("| **foo** |  |\n| --- | --- |"));
            const [first, second] = [table.child(0).child(0), table.child(0).child(1)];
            assert.equal(first.childCount, 1);
            assert.equal(first.child(0).type, schema.nodes.paragraph);
            assert.equal(first.child(0).child(0).marks[0].type, schema.marks.strong);
            assert.equal(second.child(0).type, schema.nodes.paragraph);
            assert.equal(second.child(0).content.size, 0);
        });

        test("parses the alignment of the columns", () => {
            const table = firstTable(markdownParser.parse("| foo | bar | baz | qux |\n| :-- | :-: | --: | --- |\n| 1 | 2 | 3 | 4 |"));
            for (const row of [table.child(0), table.child(1)]) {
                assert.deepEqual(
                    Array.from({ length: row.childCount }, (_, index) => row.child(index).attrs.align),
                    ["left", "center", "right", null],
                );
            }
        });

        test("parses the callouts as quotes, keeping their first line apart from the content", () => {
            const quote = markdownParser.parse("> [!NOTE] Hello world\n> foo").child(0);
            assert.equal(quote.type, schema.nodes.blockquote);
            assert.equal(quote.attrs.callout, "[!NOTE] Hello world");
            assert.equal(quote.textContent, "foo");
            assert.equal(markdownParser.parse("> foo [!NOTE]").child(0).attrs.callout, null);
        });

        test("parses the blocks of raw HTML as source, and the inline raw HTML as text with its mark", () => {
            const doc = markdownParser.parse("<div>\n*foo*\n</div>\n\nbar <kbd>baz</kbd> \\<qux>");
            assert.equal(doc.child(0).type, schema.nodes.html_block);
            assert.equal(doc.child(0).textContent, "<div>\n*foo*\n</div>");
            assert.deepEqual(
                doc.child(1).content.content.map((node) => [node.text, node.marks.map((mark) => mark.type.name)]),
                [
                    ["bar ", []],
                    ["<kbd>", ["html"]],
                    ["baz", []],
                    ["</kbd>", ["html"]],
                    [" <qux>", []],
                ],
            );
        });
    });

    describe("serializer", () => {
        test("aligns the columns to their widest cell", () => {
            assert.equal(roundTrip("| foo | bar |\n|-|-|\n| Hello world | baz |"), "| foo         | bar |\n| ----------- | --- |\n| Hello world | baz |");
        });

        test("writes delimiters of at least three characters", () => {
            assert.equal(roundTrip("| a | b |\n|-|-|\n| c | d |"), "| a   | b   |\n| --- | --- |\n| c   | d   |");
        });

        test("writes the alignment of the columns, padding the cells on its sides", () => {
            assert.equal(roundTrip("| foo | bar | baz | qux |\n| :-- | :-: | --: | --- |\n| Hello | Hello | Hello | Hello |"), "| foo   |  bar  |   baz | qux   |\n| :---- | :---: | ----: | ----- |\n| Hello | Hello | Hello | Hello |");
        });

        test("counts wide characters as two columns and combining marks as none", () => {
            assert.equal(roundTrip("| 東京 | 😀 | é |\n|-|-|-|\n| foo | bar | baz |"), "| 東京 | 😀  | é   |\n| ---- | --- | --- |\n| foo  | bar | baz |");
        });

        test("escapes the pipes in the cells", () => {
            assert.equal(roundTrip("| foo \\| bar | `baz\\|qux` |\n|-|-|"), "| foo \\| bar | `baz\\|qux` |\n| ---------- | ---------- |");
        });

        test("writes the line breaks of the cells as spaces", () => {
            const { table, table_row, table_header, paragraph, hard_break } = schema.nodes;
            const cell = table_header.create(null, paragraph.create(null, [schema.text("foo"), hard_break.create(), schema.text("bar")]));
            const doc = schema.node("doc", null, [table.create(null, table_row.create(null, cell))]);
            assert.equal(markdownSerializer.serialize(doc), "| foo bar |\n| ------- |");
        });

        test("writes empty cells", () => {
            assert.equal(roundTrip("| foo |  |\n|-|-|\n|  | bar |"), "| foo |     |\n| --- | --- |\n|     | bar |");
        });

        test("tells consecutive lists of the same type apart with alternate markers", () => {
            assert.equal(roundTrip("1. foo\n\n1) bar\n\n1. baz"), "1. foo\n\n1) bar\n\n1. baz");
            assert.equal(roundTrip("* foo\n\n- bar"), "* foo\n\n- bar");
            assert.equal(roundTrip("> 1. foo\n>\n> 1) bar"), "> 1. foo\n>\n> 1) bar");
            assert.equal(markdownParser.parse(roundTrip("1. foo\n\n1) bar")).childCount, 2);
        });

        test("aligns the numbers of the ordered lists", () => {
            const items = Array.from({ length: 10 }, (_, index) => `${index + 1}. foo`).join("\n");
            const markdown = roundTrip(items);
            assert.equal(markdown.split("\n")[0], " 1. foo");
            assert.equal(markdown.split("\n")[9], "10. foo");
        });

        test("writes tables inside quotes with the prefix of the quote", () => {
            assert.equal(roundTrip("> | foo |\n> |-|\n> | bar |"), "> | foo |\n> | --- |\n> | bar |");
        });

        test("preserves the first line of the callouts", () => {
            assert.equal(roundTrip("> [!NOTE]\n> foo"), "> [!NOTE]\n> foo");
            assert.equal(roundTrip("> [!TIP] Hello world\n> foo\n>\n> bar"), "> [!TIP] Hello world\n> foo\n>\n> bar");
            assert.equal(roundTrip("> [!WARNING] Hello world"), "> [!WARNING] Hello world");
            assert.equal(roundTrip("* > [!NOTE]\n  > foo"), "* > [!NOTE]\n  > foo");
        });

        test("preserves the raw HTML blocks", () => {
            assert.equal(roundTrip("<pre>\n~foo\n\n*bar*\n</pre>"), "<pre>\n~foo\n\n*bar*\n</pre>");
            assert.equal(roundTrip('foo\n\n<div class="bar">\n[baz](qux)\n</div>'), 'foo\n\n<div class="bar">\n[baz](qux)\n</div>');
            assert.equal(roundTrip("> <div>\n> foo\n> </div>"), "> <div>\n> foo\n> </div>");
        });

        test("preserves the inline raw HTML", () => {
            assert.equal(roundTrip("foo <kbd>Ctrl</kbd> + <kbd>S</kbd> bar"), "foo <kbd>Ctrl</kbd> + <kbd>S</kbd> bar");
            assert.equal(roundTrip('foo <span class="bar">baz</span>'), 'foo <span class="bar">baz</span>');
            assert.equal(roundTrip("<!-- foo_bar *baz* -->"), "<!-- foo_bar *baz* -->");
        });

        test("writes the inline raw HTML as it is, escaping the text around it", () => {
            const html = schema.marks.html.create();
            const paragraph = schema.node("paragraph", null, [schema.text("*foo* "), schema.text("<span data-foo=\"*bar*\" title='[baz]'>", [html]), schema.text("_qux_"), schema.text("</span>", [html])]);
            assert.equal(markdownSerializer.serialize(schema.node("doc", null, [paragraph])), "\\*foo\\* <span data-foo=\"*bar*\" title='[baz]'>\\_qux\\_</span>");
        });

        test("escapes the text that would be read as raw HTML", () => {
            const serialize = (text: string) => markdownSerializer.serialize(schema.node("doc", null, [schema.node("paragraph", null, schema.text(text))]));
            assert.equal(serialize("foo <span> bar </span>"), "foo \\<span> bar \\</span>");
            assert.equal(serialize("<div"), "\\<div");
            assert.equal(serialize("<!-- foo -->"), "\\<!-- foo -->");
            assert.equal(serialize("1 < 2 > 0"), "1 < 2 > 0");
        });

        test("preserves the text before the images", () => {
            assert.equal(roundTrip("# foo\n\nbar ![](image.jpg) baz"), "# foo\n\nbar ![](image.jpg) baz");
            assert.equal(roundTrip("foo\n\nbar ![](image.jpg) baz"), "foo\n\nbar ![](image.jpg) baz");
        });

        test("writes no blank lines for empty paragraphs", () => {
            const paragraph = (text?: string) => schema.node("paragraph", null, text ? schema.text(text) : undefined);
            const serialize = (...content: Node[]) => markdownSerializer.serialize(schema.node("doc", null, content));
            assert.equal(serialize(paragraph("foo"), paragraph(), paragraph("bar")), "foo\n\nbar");
            assert.equal(serialize(paragraph("foo"), paragraph()), "foo");
            assert.equal(serialize(paragraph("foo"), paragraph(), paragraph(), paragraph("bar")), "foo\n\nbar");
        });
    });
});
