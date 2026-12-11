<?php

declare(strict_types=1);

namespace Drupal\quietcount;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * The current time in the site's default timezone.
 *
 * Days are counted in the site timezone, whatever the timezone of the
 * visitor or of the administrator reading the report.
 */
final class SiteClock {

  public function __construct(
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the time of the current request.
   */
  public function now(): \DateTimeImmutable {
    $timezone = $this->configFactory->get('system.date')->get('timezone.default') ?: date_default_timezone_get();

    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
      ->setTimezone(new \DateTimeZone($timezone));
  }

}
