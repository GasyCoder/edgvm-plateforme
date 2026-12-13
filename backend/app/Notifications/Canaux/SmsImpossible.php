<?php

namespace App\Notifications\Canaux;

use RuntimeException;

/**
 * SMS non envoyé ; le message dit pourquoi, en clair, pour la scolarité.
 */
class SmsImpossible extends RuntimeException {}
