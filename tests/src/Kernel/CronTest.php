<?php

declare(strict_types=1);

namespace Drupal\Tests\quietcount\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that cron forgets the visitors of the past days.
 *
 * @group quietcount
 */
#[Group('quietcount')]
#[RunTestsInSeparateProcesses]
final class CronTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'quietcount'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installSchema('quietcount', ['quietcount_daily', 'quietcount_seen', 'quietcount_salt']);
  }

  /**
   * Cron purges past fingerprints and keeps today's and the counters.
   */
  public function testCronPurgesThePast(): void {
    $storage = $this->container->get('quietcount.storage');
    $today = $this->container->get('quietcount.clock')->now()->format('Y-m-d');

    $storage->increment('/about', '2000-01-01', TRUE);
    $storage->markSeen('past', '2000-01-01');
    $storage->markSeen('today', $today);

    $this->container->get('module_handler')->invoke('quietcount', 'cron');

    $this->assertTrue($storage->markSeen('past', '2000-01-01'), 'Past fingerprints are forgotten.');
    $this->assertFalse($storage->markSeen('today', $today), 'Fingerprints of today are kept.');
    $this->assertSame(1, $storage->stats('/about')->views, 'Counters are kept.');
  }

}
