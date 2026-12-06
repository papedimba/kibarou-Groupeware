<?php
/**
 * @var array<string,mixed> $space @var array<int,string> $roles @var list<array<string,mixed>> $people
 * @var list<array<string,mixed>> $spaces @var bool $canCreateSpace @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Documents\DocumentService;

$sid = (int) $space['id'];
$this->layout('layouts/app', ['title' => 'Membres de l\'espace', 'breadcrumbs' => [['Documents', '/documents'], [$space['name'], "/documents/spaces/$sid"], ['Membres', null]]]);
$current = isset($old['roles']) && is_array($old['roles']) ? $old['roles'] : $roles;
ob_start();
?>
<div class="kb-page-title"><h1>Membres — <?= e($space['name']) ?></h1></div>
<form method="post" action="<?= e(url("/documents/spaces/$sid/settings")) ?>" class="card card-body">
    <?= csrf_field() ?>
    <div class="mb-3 kb-form-narrow"><label class="form-label" for="s-name">Nom de l'espace</label>
        <input class="form-control<?= invalid($errors, 'name') ?>" id="s-name" name="name" maxlength="150" required value="<?= e($old['name'] ?? $space['name']) ?>"><?= field_error($errors, 'name') ?></div>
    <p class="text-secondary small">Lecture : consulter et télécharger. Contribution : envoyer, nouvelles versions, renommer, déplacer, mettre ses fichiers à la corbeille. Gestion : tout, dont la corbeille et les membres.</p>
    <?php if (isset($errors['members'])): ?><div class="alert alert-danger"><?= e($errors['members']) ?></div><?php endif; ?>
    <table class="table align-middle kb-doc-members">
        <thead><tr><th scope="col">Personne</th><th scope="col">Accès</th></tr></thead>
        <tbody>
            <?php foreach ($people as $p): $pid = (int) $p['id']; $r = (string) ($current[$pid] ?? ''); ?>
                <tr>
                    <th scope="row" class="fw-normal"><label for="r-<?= $pid ?>"><?= e($p['name']) ?></label></th>
                    <td><select class="form-select form-select-sm" id="r-<?= $pid ?>" name="roles[<?= $pid ?>]">
                        <option value="">Aucun</option>
                        <?php foreach (DocumentService::ROLES as $key => $label): ?><option value="<?= $key ?>"<?= $r === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div><button class="btn btn-primary" type="submit">Enregistrer</button></div>
</form>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => $sid, 'canCreateSpace' => $canCreateSpace]) ?>
