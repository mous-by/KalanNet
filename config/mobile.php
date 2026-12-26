<?php

/*
 * Application mobile (Play Store) : versions annoncées aux téléphones.
 * - version_min : en dessous, l'application bloque et demande la mise à jour (faille, changement incompatible).
 * - version_derniere : en dessous, elle propose la mise à jour (« Plus tard » possible).
 * À changer dans le .env après chaque publication sur le Play Store, puis « php artisan optimize ».
 */
return [
    'version_min' => env('MOBILE_VERSION_MIN', '1.0.0'),
    'version_derniere' => env('MOBILE_VERSION_DERNIERE', '1.0.4'),
    'android_package' => env('MOBILE_ANDROID_PACKAGE', 'com.kalannet.mobile'),
];
