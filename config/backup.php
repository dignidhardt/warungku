<?php

return [
    'passphrase' => env('WARUNGKU_BACKUP_PASSPHRASE'),
    'lokal_dir' => env('BACKUP_LOKAL_DIR', 'backup-lokal'),
    'retensi' => 14,
    'folder_drive' => 'Warungku',
    'max_upload' => 200 * 1024 * 1024,
];
