<?php

/**
 * The WordCraft web editor (open source, github.com/storytold/wordcraft) that staff use to edit .docx files.
 * The 117 MB build is not kept in git (GitHub refuses files over 100 MB): `php artisan wordcraft:install`
 * downloads this exact official release and refuses it unless the SHA-256 matches.
 */
return [
    'version' => '0.20.2',
    'url' => 'https://github.com/storytold/wordcraft/releases/download/v0.20.2/wordcraft-web-0.20.2.zip',
    'sha256' => 'c77ff469f15e4e998dabd7dfacd8f2b9b3cec2fdb88309b9dc3bd96dcfc6ad63',
    'dir' => public_path('vendor/wordcraft'),
    'max_upload_mb' => 25,
    'keep_autosaves' => 10,

    // Grammar and spelling check (LanguageTool). Leave empty to switch the feature off: documents are never sent to a
    // public service. Point it at a LanguageTool server you run yourself, e.g. http://127.0.0.1:8081
    'languagetool_url' => env('LANGUAGETOOL_URL'),
    'languagetool_timeout' => 25,
    'grammar_max_chars' => 60000,
];
