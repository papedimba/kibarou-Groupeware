<?php
/** @var list<array<string,mixed>> $spaces @var bool $canCreateSpace @var array<string,string> $errors @var array<string,mixed> $old */
$this->layout('layouts/app', ['title' => 'Nouvel espace libre', 'breadcrumbs' => [['Documents', '/documents'], ['Nouvel espace libre', null]]]);
ob_start();
?>
<div class="kb-page-title"><h1>Nouvel espace libre</h1></div>
<form method="post" action="<?= e(url('/documents/spaces')) ?>" class="card card-body kb-form-narrow">
    <?= csrf_field() ?>
    <p class="text-secondary">Un espace pour un groupe qui n'est ni un service ni un projet (comité, direction…). Vous en serez gestionnaire ; vous choisirez ensuite ses membres.</p>
    <div class="mb-3"><label class="form-label" for="s-name">Nom de l'espace</label>
        <input class="form-control<?= invalid($errors, 'name') ?>" id="s-name" name="name" maxlength="150" required value="<?= e($old['name'] ?? '') ?>"><?= field_error($errors, 'name') ?></div>
    <div><button class="btn btn-primary" type="submit">Créer l'espace</button></div>
</form>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => null, 'canCreateSpace' => $canCreateSpace]) ?>
