<?php

declare(strict_types=1);

namespace Drupal\quietcount;

use Drupal\Core\Site\Settings;
use Quietcount\KeySigner;

/**
 * Builds the signer of page keys from the site's hash salt.
 *
 * The secret is derived from $settings['hash_salt'] rather than being the
 * hash salt itself, so a signature reveals nothing usable elsewhere in
 * Drupal. Nothing has to be configured.
 */
final class KeySignerFactory {

  /**
   * Creates the key signer.
   */
  public static function create(): KeySigner {
    return new KeySigner(hash_hmac('sha256', 'quietcount page keys', Settings::getHashSalt()));
  }

}
