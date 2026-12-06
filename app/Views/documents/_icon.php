<?php
/** @var ?string $ext */
$icon = match ($ext) {
    'pdf', 'doc', 'docx', 'odt', 'txt' => 'file-text',
    'xls', 'xlsx', 'ods', 'csv' => 'file-spreadsheet',
    'ppt', 'pptx', 'odp' => 'presentation',
    'jpg', 'jpeg', 'png', 'webp', 'heic' => 'file-image',
    'dwg', 'dxf' => 'ruler',
    'zip' => 'file-archive',
    default => 'file',
};
?><span class="kb-doc-icon kb-doc-icon-<?= e($icon) ?>" aria-hidden="true"><i data-lucide="<?= $icon ?>"></i></span>
