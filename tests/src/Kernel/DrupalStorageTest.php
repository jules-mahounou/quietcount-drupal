<?php

declare(strict_types=1);

namespace Drupal\Tests\quietcount\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\quietcount\DrupalStorage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Quietcount\PageStats;

/**
 * Tests the storage of the counters in the Drupal database.
 *
 * @group quietcount
 */
#[Group('quietcount')]
#[RunTestsInSeparateProcesses]
final class DrupalStorageTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['quietcount'];

  /**
   * The storage under test.
   */
  private DrupalStorage $storage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('quietcount', ['quietcount_daily', 'quietcount_seen', 'quietcount_salt']);
    $this->storage = $this->container->get('quietcount.storage');
  }

  /**
   * Views and unique visitors add up, per page.
   */
  public function testIncrement(): void {
    $this->storage->increment('/about', '2026-03-01', TRUE);
    $this->storage->increment('/about', '2026-03-01', FALSE);
    $this->storage->increment('/about', '2026-03-02', TRUE);
    $this->storage->increment('/contact', '2026-03-01', TRUE);

    $stats = $this->storage->stats('/about');
    $this->assertSame(3, $stats->views);
    $this->assertSame(2, $stats->visitors);
    $this->assertSame(0, $this->storage->stats('/unknown')->views);
  }

  /**
   * Keys are compared exactly, case and accents included.
   */
  public function testKeysAreComparedExactly(): void {
    $this->storage->increment('/About', '2026-03-01', TRUE);
    $this->storage->increment('/café', '2026-03-01', TRUE);

    $this->assertSame(0, $this->storage->stats('/about')->views);
    $this->assertSame(0, $this->storage->stats('/cafe')->views);
    $this->assertSame(1, $this->storage->stats('/café')->views);
  }

  /**
   * A fingerprint is new only once.
   */
  public function testMarkSeen(): void {
    $this->assertTrue($this->storage->markSeen('fingerprint-1', '2026-03-01'));
    $this->assertFalse($this->storage->markSeen('fingerprint-1', '2026-03-01'));
    $this->assertTrue($this->storage->markSeen('fingerprint-2', '2026-03-01'));
  }

  /**
   * Each day has its own salt, stable during the day.
   */
  public function testSalt(): void {
    $salt = $this->storage->salt('2026-03-01');

    $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $salt);
    $this->assertSame($salt, $this->storage->salt('2026-03-01'));
    $this->assertNotSame($salt, $this->storage->salt('2026-03-02'));
  }

  /**
   * Purge forgets past fingerprints and salts, and keeps the rest.
   */
  public function testPurgeBefore(): void {
    $this->storage->increment('/about', '2026-03-01', TRUE);
    $this->storage->markSeen('old', '2026-03-01');
    $this->storage->markSeen('today', '2026-03-02');
    $oldSalt = $this->storage->salt('2026-03-01');
    $todaySalt = $this->storage->salt('2026-03-02');

    $this->storage->purgeBefore('2026-03-02');

    $this->assertTrue($this->storage->markSeen('old', '2026-03-01'), 'Past fingerprints are forgotten.');
    $this->assertFalse($this->storage->markSeen('today', '2026-03-02'), 'Fingerprints of the day are kept.');
    $this->assertNotSame($oldSalt, $this->storage->salt('2026-03-01'), 'Past salts are forgotten.');
    $this->assertSame($todaySalt, $this->storage->salt('2026-03-02'), 'The salt of the day is kept.');
    $this->assertSame(1, $this->storage->stats('/about')->views, 'Counters are kept.');
  }

  /**
   * Stats and top can be limited to a period, both ends included.
   */
  public function testPeriod(): void {
    foreach (['2026-03-01', '2026-03-02', '2026-03-03', '2026-03-04'] as $day) {
      $this->storage->increment('/about', $day, TRUE);
    }
    $this->storage->increment('/old', '2026-02-01', TRUE);

    $this->assertSame(2, $this->storage->stats('/about', '2026-03-02', '2026-03-03')->views);
    $this->assertSame(3, $this->storage->stats('/about', '2026-03-02')->views);
    $this->assertSame(2, $this->storage->stats('/about', NULL, '2026-03-02')->views);
    $this->assertSame(['/about'], $this->keys($this->storage->top(10, '2026-03-01')));
  }

  /**
   * Top sorts by views, then by key, and respects the limit.
   */
  public function testTop(): void {
    $this->addViews('/b', 2);
    $this->addViews('/a', 2);
    $this->addViews('/c', 5);
    $this->addViews('/d', 1);

    $top = $this->storage->top(3);

    $this->assertSame(['/c', '/a', '/b'], $this->keys($top));
    $this->assertSame(5, $top[0]->views);
    $this->assertSame(1, $top[0]->visitors);
    $this->assertSame([], $this->storage->top(0));
  }

  /**
   * Adds views to a page, the first one by a new visitor.
   */
  private function addViews(string $key, int $views): void {
    for ($i = 0; $i < $views; $i++) {
      $this->storage->increment($key, '2026-03-01', $i === 0);
    }
  }

  /**
   * Returns the keys of a top list.
   *
   * @param list<\Quietcount\PageStats> $top
   *   The top list.
   *
   * @return list<string>
   *   The page keys.
   */
  private function keys(array $top): array {
    return array_map(static fn (PageStats $stats): string => $stats->key, $top);
  }

}
