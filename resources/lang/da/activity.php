<?php

/**
 * Danish activity log texts. Keys mirror resources/lang/en/activity.php;
 * anything missing here falls back to English in the panel.
 */
return [
    'auth' => [
        'fail' => 'Mislykket login',
        'success' => 'Loggede ind',
        'password-reset' => 'Nulstillede adgangskoden',
        'reset-password' => 'Bad om at nulstille adgangskoden',
        'checkpoint' => 'Totrinsbekræftelse blev krævet',
        'recovery-token' => 'Brugte en gendannelseskode',
        'token' => 'Bestod totrinsbekræftelsen',
        'ip-blocked' => 'Blokerede en anmodning fra en ikke-godkendt IP-adresse for :identifier',
        'sftp' => [
            'fail' => 'Mislykket SFTP-login',
        ],
    ],
    'user' => [
        'user' => [
            'create' => 'Oprettede brugeren :email',
        ],
        'account' => [
            'email-changed' => 'Skiftede e-mail fra :old til :new',
            'password-changed' => 'Skiftede adgangskode',
        ],
        'api-key' => [
            'create' => 'Oprettede API-nøglen :identifier',
            'delete' => 'Slettede API-nøglen :identifier',
        ],
        'ssh-key' => [
            'create' => 'Tilføjede SSH-nøglen :fingerprint',
            'delete' => 'Fjernede SSH-nøglen :fingerprint',
        ],
        'two-factor' => [
            'create' => 'Slog totrinsbekræftelse til',
            'delete' => 'Slog totrinsbekræftelse fra',
        ],
    ],
    'server' => [
        'reinstall' => 'Geninstallerede serveren',
        'console' => [
            'command' => 'Kørte ":command" på serveren',
        ],
        'power' => [
            'start' => 'Startede serveren',
            'stop' => 'Stoppede serveren',
            'restart' => 'Genstartede serveren',
            'kill' => 'Tvang serveren til at stoppe',
        ],
        'backup' => [
            'download' => 'Downloadede backuppen :name',
            'delete' => 'Slettede backuppen :name',
            'restore' => 'Gendannede backuppen :name (slettede filer: :truncate)',
            'restore-complete' => 'Gendannelsen af backuppen :name er færdig',
            'restore-failed' => 'Gendannelsen af backuppen :name mislykkedes',
            'start' => 'Startede backuppen :name',
            'complete' => 'Backuppen :name er færdig',
            'fail' => 'Backuppen :name mislykkedes',
            'lock' => 'Låste backuppen :name',
            'unlock' => 'Låste backuppen :name op',
        ],
        'database' => [
            'create' => 'Oprettede databasen :name',
            'rotate-password' => 'Lavede ny adgangskode til databasen :name',
            'delete' => 'Slettede databasen :name',
        ],
        'file' => [
            'compress_one' => 'Pakkede :directory:files.0',
            'compress_other' => 'Pakkede :count filer i :directory',
            'read' => 'Åbnede :file',
            'copy' => 'Lavede en kopi af :file',
            'create-directory' => 'Oprettede mappen :directory:name',
            'decompress' => 'Pakkede :files ud i :directory',
            'delete_one' => 'Slettede :directory:files.0',
            'delete_other' => 'Slettede :count filer i :directory',
            'download' => 'Downloadede :file',
            'pull' => 'Hentede en fil fra :url til :directory',
            'rename_one' => 'Omdøbte :directory:files.0.from til :directory:files.0.to',
            'rename_other' => 'Omdøbte :count filer i :directory',
            'write' => 'Gemte ændringer i :file',
            'upload' => 'Startede en upload',
            'uploaded' => 'Uploadede :directory:file',
        ],
        'sftp' => [
            'denied' => 'SFTP-adgang blev afvist på grund af rettigheder',
            'create_one' => 'Oprettede :files.0',
            'create_other' => 'Oprettede :count nye filer',
            'write_one' => 'Ændrede :files.0',
            'write_other' => 'Ændrede :count filer',
            'delete_one' => 'Slettede :files.0',
            'delete_other' => 'Slettede :count filer',
            'create-directory_one' => 'Oprettede mappen :files.0',
            'create-directory_other' => 'Oprettede :count mapper',
            'rename_one' => 'Omdøbte :files.0.from til :files.0.to',
            'rename_other' => 'Omdøbte eller flyttede :count filer',
        ],
        'allocation' => [
            'create' => 'Tilføjede porten :allocation',
            'notes' => 'Ændrede noten for :allocation fra ":old" til ":new"',
            'primary' => 'Gjorde :allocation til primær port',
            'delete' => 'Fjernede porten :allocation',
        ],
        'schedule' => [
            'create' => 'Oprettede planlægningen :name',
            'update' => 'Ændrede planlægningen :name',
            'execute' => 'Kørte planlægningen :name manuelt',
            'delete' => 'Slettede planlægningen :name',
        ],
        'task' => [
            'create' => 'Tilføjede opgaven ":action" til planlægningen :name',
            'update' => 'Ændrede opgaven ":action" i planlægningen :name',
            'delete' => 'Slettede en opgave fra planlægningen :name',
        ],
        'settings' => [
            'rename' => 'Omdøbte serveren fra :old til :new',
            'description' => 'Ændrede beskrivelsen fra :old til :new',
        ],
        'startup' => [
            'edit' => 'Ændrede :variable fra ":old" til ":new"',
            'image' => 'Skiftede Docker-image fra :old til :new',
        ],
        'subuser' => [
            'create' => 'Tilføjede :email som bruger',
            'update' => 'Ændrede rettighederne for :email',
            'delete' => 'Fjernede :email som bruger',
        ],
    ],
];
