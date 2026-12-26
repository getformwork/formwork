# Contributing to Formwork

👋 Thank you for being interested in Formwork! Issues and pull requests are always welcome.

➡️ Please take a moment to read these guidelines. The aim of this document is to keep contributors input always effective and manage the project as easily as possible.

This project follows a [Code of Conduct](CODE_OF_CONDUCT.md). By participating you are expected to uphold it.

## Asking questions

The [**Issues tracker**](https://github.com/getformwork/formwork/issues) is for bug reports and feature requests only.

➡️ **For support, questions and general ideas please use [GitHub Discussions](https://github.com/getformwork/formwork/discussions) or the Formwork channel on the [Discord Chat](https://discord.gg/5Q3BmNY).**

🔒 **Security vulnerabilities must not be reported in public issues.** Follow the [security policy](SECURITY.md) instead.

## Submitting issues

Always search for similar issues before opening a new one.

### Bug reports

🐛 Good bug reports are extremely helpful. Please update Formwork before reporting, to be sure the bug has not already been fixed in a recent release. Always give context and instructions to replicate the problem: Formwork and PHP versions, web server, steps to reproduce, expected and actual behavior.

### Feature requests

🌟 Feature requests are welcome, but take a moment to find out whether your idea fits with the scope of Formwork. **It's always up to you** convincing of the merits of the feature you're proposing. Consider opening a thread in the *Ideas* category of [Discussions](https://github.com/getformwork/formwork/discussions/categories/ideas) first.

### Translations

🌍 If you want to translate Formwork in another language or improve an existing translation, submit a [**pull request**](#submitting-pull-requests) instead of an issue.

## Submitting pull requests

Good pull requests such as patches, translations, improvements and new features are a valuable help. They should remain focused and avoid containing unrelated commits. Also remember they have to fit with the aims of the project.

➡️ **Please ask before** embarking on any significant pull request (e.g. implementing features, refactoring code), otherwise you risk spending a lot of time working on something that might not be merged into Formwork.

### Development setup

Fork and clone the repository, then install the dependencies:

```shell
composer install
```

To try your changes you need a site. Clone the [starter site](https://github.com/getformwork/starter-site) next to the `formwork` folder and create there a `composer.local.json` file, which uses your copy of Formwork:

```json
{
    "repositories": [{ "type": "path", "url": "../formwork" }],
    "require": { "getformwork/formwork": "@dev" }
}
```

Then install it and run the server:

```shell
COMPOSER=composer.local.json composer install
vendor/bin/formwork serve
```

Open pull requests for Formwork 3.0 against the `3.x` branch. The administration panel is in [its own repository](https://github.com/getformwork/plugin-panel).

### Documentation comments

Keep comments short: write what the name and the types do not already say.

- **Descriptions** are a single line without a final dot. Add a second paragraph only for a behavior that may surprise who uses the code
- **Methods** start with a verb in the imperative, followed by an article:
  - `Get the page route` for what the object already has
  - `Return a copy of the collection` for what is created by the call
  - `Check if the page is published` for booleans
- **Properties and constants** are nouns without an article, like `Current translation`. Boolean properties start with `Whether`
- **Classes**, interfaces, traits and enums always have a description of what they do, which starts with a verb in the third person, like `Groups pages and filters, sorts and paginates them`. Interfaces start with `Interface for`, base classes with `Base class of`, exceptions with `Thrown when` and events with `Dispatched`
- **`@param` and `@return`** have a description only when the name and the type are not enough, like the unit of a number or the meaning of `null`. Boolean parameters start with `Whether to`
- **`@throws`** always has a description starting with `If`
- `ID` and `URI` are uppercase. Write `null`, `true`, `false` and code between backticks

### Before submitting

Make sure the checks run by CI pass locally:

```shell
composer rector:check  # automated refactoring rules
composer fix:check     # coding style (use `composer fix` to fix it)
composer phpstan       # static analysis
composer test          # PHPUnit tests
```

Add or update tests for the code you change whenever possible, and describe what the pull request does and why.

## License

By contributing to Formwork you agree that your contributions will be licensed under the [MIT License](LICENSE).
