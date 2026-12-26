# <img src=".github/icon.svg" height="28"> Formwork

[![PHP from Packagist](https://img.shields.io/packagist/php-v/getformwork/formwork.svg?color=%237a86b8&version=3.x-dev)](#requirements)
[![PHPStan Level](https://img.shields.io/badge/PHPStan-level%208-brightgreen)](https://github.com/phpstan/phpstan)
[![GitHub Actions Workflow Status](https://img.shields.io/github/actions/workflow/status/getformwork/formwork/check-php.yaml)](https://github.com/getformwork/formwork/actions/workflows/check-php.yaml)
[![GitHub Release Date](https://img.shields.io/github/release-date/getformwork/formwork.svg)](https://github.com/getformwork/formwork/releases/latest)
[![GitHub All Releases](https://img.shields.io/github/downloads/getformwork/formwork/total.svg)](https://github.com/getformwork/formwork/releases)
[![Packagist](https://img.shields.io/packagist/dt/getformwork/formwork.svg?color=%23f28d1a&label=Packagist%20downloads)](https://packagist.org/packages/getformwork/formwork)

🏗 Formwork is a simple, fast and flexible flat-file CMS that allows you to create and manage websites without the need for a database.

## Features

- 🗂️ File-based structure
- 📝 Markdown + YAML for your content
- 🪗 Flexible structured content
- 💡 Intuitive API
- 🛠️ Administration panel, with the [panel plugin](https://github.com/getformwork/plugin-panel)

![](.github/formwork.png)

## Requirements

- PHP **8.4.1** or higher
- PHP extensions `dom`, `exif`, `fileinfo`, `filter`, `gd`, `libxml`, `mbstring`, `openssl`, `session`, `tokenizer`, `zlib`

## Installing

This repository contains Formwork itself, which is installed in the `vendor` folder of a site. To create a site use the [starter site](https://github.com/getformwork/starter-site):

```shell
composer create-project getformwork/starter-site my-site
```

> [!WARNING]
> `composer create-project getformwork/formwork` was the command for Formwork 2.x. To create a site with that version use `composer create-project getformwork/formwork:^2.0`.

## Running Formwork server

You can test your site right away with the `serve` command, a customized wrapper of the [PHP Built-in web server](https://www.php.net/manual/en/features.commandline.webserver.php).

> [!IMPORTANT]
> As with PHP CLI web server, Formwork server is intended for **testing purposes** and not for production environments.

Navigate to the folder of the site and run the following command:

```shell
vendor/bin/formwork serve
```

If you prefer you can run the server through Composer:

```shell
composer serve
```

## Documentation

Guides and API reference are available on [getformwork.org](https://getformwork.org).

## Community and support

- 💬 Ask questions and share ideas in [GitHub Discussions](https://github.com/getformwork/formwork/discussions) or on the [Discord chat](https://discord.gg/f7CnnaVdvH)
- 🐛 Report bugs and request features in the [issue tracker](https://github.com/getformwork/formwork/issues)
- 🔒 Report vulnerabilities privately, following the [security policy](SECURITY.md)

## Contributing

Contributions are welcome! Please read the [contributing guidelines](CONTRIBUTING.md) before opening an issue or a pull request.

## License

Formwork is open-source software released under the [MIT License](LICENSE).
