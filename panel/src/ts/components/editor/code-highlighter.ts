import { tagHighlighter, tags } from "@lezer/highlight";

/**
 * Highlighter of the code in the editors, which gives the tokens the classes of the code theme of
 * the panel, the same of the code shown by the error pages
 *
 * The tokens are grouped as close as possible to the highlighting of the code on the site of
 * Formwork (Prism). Used by the code editor (CodeMirror) and by the code blocks of the Markdown
 * editor
 */
export const codeHighlighter = tagHighlighter([
    { tag: [tags.keyword, tags.self, tags.attributeValue, tags.monospace], class: "token-keyword" },
    { tag: [tags.name, tags.typeName, tags.className, tags.namespace, tags.labelName, tags.macroName, tags.attributeName, tags.contentSeparator, tags.inserted, tags.function(tags.variableName), tags.function(tags.propertyName)], class: "token-name" },
    { tag: [tags.variableName, tags.propertyName, tags.regexp], class: "token-var" },
    { tag: [tags.number, tags.bool, tags.null, tags.atom, tags.tagName, tags.deleted], class: "token-number" },
    { tag: [tags.string, tags.special(tags.string), tags.escape, tags.character, tags.link, tags.url], class: "token-string" },
    { tag: [tags.comment, tags.documentMeta, tags.annotation], class: "token-comment" },
    // Punctuation, operators, the marks of Markdown, e.g. `**`, and other marks, e.g. `---` in YAML
    { tag: [tags.punctuation, tags.operator, tags.processingInstruction, tags.meta], class: "token-punctuation" },
    // Markdown
    { tag: tags.heading, class: "token-heading" },
    { tag: tags.emphasis, class: "token-emphasis" },
    { tag: tags.strong, class: "token-strong" },
    { tag: tags.strikethrough, class: "token-strikethrough" },
]);
