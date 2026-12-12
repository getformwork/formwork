<?php if ($this->assets()->has('@panel/js/app.min.js')): ?>
    <script type="importmap"><?= Formwork\Parsers\Json::encode(['imports' => ['formwork/panel' => $this->assets()->get('@panel/js/app.min.js')->uri(includeVersion: true)]], ['escapeHtml' => true]) ?></script>
<?php endif ?>

<?php foreach ($this->assets()->scripts() as $script): ?>
    <script <?= $this->attr(['src' => $script->uri(includeVersion: true), 'integrity' => $script->integrityHash(), 'type' => $script->getMeta('module') ? 'module' : null]) ?>></script>
<?php endforeach ?>

<?php if ($this->assets()->has('@panel/js/app.min.js')): ?>
    <script type="module">
        import { app } from "formwork/panel";
        app.load(<?= Formwork\Parsers\Json::encode($panel->getAppConfig(), ['escapeHtml' => true]) ?>);
    </script>
<?php endif ?>
