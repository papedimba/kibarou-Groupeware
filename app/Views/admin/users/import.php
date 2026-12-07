<?php
/**
 * Lot 16 : création des comptes à partir des boîtes mail du domaine (super administrateur).
 * @var list<array{email:string,first_name:string,last_name:string}> $candidates @var string|null $error
 * @var list<array<string,mixed>> $roles @var int $defaultRole @var string $domain @var list<array<string,mixed>> $departments
 */
$this->layout('layouts/app', ['title' => 'Importer depuis les boîtes mail', 'breadcrumbs' => [['Administration', '/admin'], ['Utilisateurs', '/admin/users'], ['Importer', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Importer depuis les boîtes mail</h1>
        <p class="kb-band-lead">Boîtes @<?= e($domain) ?> sans compte intranet. Les boîtes d'un seul mot (contact, compta…) sont décochées d'office ; chaque personne cochée reçoit une invitation dans sa boîte pour choisir son mot de passe.</p></div>
</div>
<?php if ($error !== null): ?>
    <div class="alert alert-danger" role="alert">Liste des boîtes indisponible : <?= e($error) ?></div>
<?php elseif ($candidates === []): ?>
    <div class="alert alert-info" role="status">Toutes les boîtes du domaine ont déjà un compte.</div>
<?php else: ?>
<form method="post" action="<?= e(url('/admin/users/import')) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-6">
            <label class="form-label" for="role_id">Rôle de tous les comptes créés</label>
            <select class="form-select" id="role_id" name="role_id">
                <?php foreach ($roles as $r): ?>
                    <option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === $defaultRole ? ' selected' : '' ?>><?= e($r['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="department_id">Service (facultatif)</label>
            <select class="form-select" id="department_id" name="department_id">
                <option value="">Aucun, à régler fiche par fiche</option>
                <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
    </div></div>
    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table mb-0 align-middle kb-table-stack">
                <thead><tr><th scope="col">Créer</th><th scope="col">Boîte mail</th><th scope="col">Prénom</th><th scope="col">Nom</th></tr></thead>
                <tbody>
                <?php foreach ($candidates as $i => $c): ?>
                    <tr>
                        <td data-label="Créer">
                            <input type="hidden" name="rows[<?= $i ?>][email]" value="<?= e($c['email']) ?>">
                            <input class="form-check-input" type="checkbox" name="rows[<?= $i ?>][pick]" value="1" id="pick<?= $i ?>"<?= $c['last_name'] !== '' ? ' checked' : '' ?>>
                            <label class="visually-hidden" for="pick<?= $i ?>">Créer le compte de <?= e($c['email']) ?></label>
                        </td>
                        <td class="kb-cell-title"><?= e($c['email']) ?></td>
                        <td data-label="Prénom"><label class="visually-hidden" for="fn<?= $i ?>">Prénom</label><input class="form-control" id="fn<?= $i ?>" name="rows[<?= $i ?>][first_name]" value="<?= e($c['first_name']) ?>" maxlength="100"></td>
                        <td data-label="Nom"><label class="visually-hidden" for="ln<?= $i ?>">Nom</label><input class="form-control" id="ln<?= $i ?>" name="rows[<?= $i ?>][last_name]" value="<?= e($c['last_name']) ?>" maxlength="100"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <button class="btn btn-primary" type="submit"><i data-lucide="user-plus" aria-hidden="true"></i> Créer les comptes cochés</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('/admin/users')) ?>">Annuler</a>
</form>
<?php endif; ?>
