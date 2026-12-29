<!DOCTYPE html>
<html lang="en">

<head>
    <title>Internal Server Error | Formwork</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            max-width: 32rem;
            padding: 1rem;
            margin: 4rem auto;
            background-color: #f7f7f7;
            color: #262626;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            text-align: center;
        }

        code {
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>
    <h1>Oops, something went wrong!</h1>
    <p>Formwork encountered an error while serving your request.<br>If you are the maintainer of this site, please check Formwork configuration or the server log for errors.</p>
    <?php if ($message !== null) : ?>
        <p><code><?= htmlspecialchars($message) ?></code></p>
    <?php endif ?>
</body>

</html>
