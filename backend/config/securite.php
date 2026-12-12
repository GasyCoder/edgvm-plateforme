<?php

return [

    /*
    | Politique de contenu (CSP) de l'interface : « appliquer » bloque ce qui n'est pas prévu,
    | « observer » ne fait que le signaler dans la console du navigateur (mise en place progressive, recherche d'un blocage).
    */
    'csp' => env('CSP_MODE', 'appliquer'),

];
