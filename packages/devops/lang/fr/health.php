<?php

return [
    'failed_jobs' => [
        'label' => 'Aucune tâche de fond en échec dans les dernières :hours h',
        'message' => '{0} Aucune tâche de fond en échec dans les dernières :hours h|{1} 1 tâche de fond en échec dans les dernières :hours h|[2,*] :count tâches de fond en échec dans les dernières :hours h',
    ],
    'mail' => [
        'label' => 'Les courriels sont envoyés',
        'not_sent' => 'Les courriels sont écrits dans le journal, pas envoyés',
        'not_configured' => 'La configuration des courriels est invalide',
        'connection_failed' => 'La connexion au serveur de courriels a échoué',
    ],
    'check_failed_mail_subject' => 'Vérification de santé en échec sur :url',
];
