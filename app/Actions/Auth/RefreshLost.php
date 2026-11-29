<?php

namespace App\Actions\Auth;

use RuntimeException;

/**
 * Refresh concurrent perdu à la révocation conditionnelle : levée dans la transaction pour l'annuler, puis
 * traduite en 409 refresh_in_progress par RefreshSession.
 */
final class RefreshLost extends RuntimeException {}
