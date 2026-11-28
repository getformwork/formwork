import { css } from "@codemirror/lang-css";
import { html } from "@codemirror/lang-html";
import { javascript } from "@codemirror/lang-javascript";
import { json } from "@codemirror/lang-json";
import { markdown } from "@codemirror/lang-markdown";
import { php } from "@codemirror/lang-php";
import { xml } from "@codemirror/lang-xml";
import { yaml } from "@codemirror/lang-yaml";
import type { Language } from "@codemirror/language";
import { highlightTree } from "@lezer/highlight";
import { codeHighlighter } from "./code-highlighter";
import type { CodeLanguage } from "./markdown-code-blocks";

/**
 * PHP inside HTML, which starts with `<?php` or `<?=`
 */
const phpLanguage = php().language;

/**
 * PHP code alone, without the opening tag
 */
const plainPhpLanguage = php({ plain: true }).language;

/**
 * Parsers of the languages of the code blocks by their names
 */
const languages: Record<string, Language> = {
    css: css().language,
    html: html().language,
    javascript: javascript().language,
    json: json().language,
    jsx: javascript({ jsx: true }).language,
    markdown: markdown().language,
    php: phpLanguage,
    tsx: javascript({ jsx: true, typescript: true }).language,
    typescript: javascript({ typescript: true }).language,
    xml: xml().language,
    yaml: yaml().language,
};

/**
 * Highlight code in a language, calling a function with the range and the classes of each token
 */
export function highlightCode(codeLanguage: CodeLanguage, code: string, callback: (from: number, to: number, classes: string) => void) {
    const language = languages[codeLanguage.name];

    if (!language) {
        return;
    }

    // Snippets of PHP often leave out the opening tag
    const parser = language === phpLanguage && !code.includes("<?") ? plainPhpLanguage.parser : language.parser;
    highlightTree(parser.parse(code), codeHighlighter, callback);
}
