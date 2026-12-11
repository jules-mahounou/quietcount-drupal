<?php

declare(strict_types=1);

namespace Drupal\quietcount;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Database\Query\SelectInterface;
use Quietcount\PageStats;
use Quietcount\Storage\StorageInterface;

/**
 * Stores the counters in the Drupal database.
 *
 * Uses the tables declared in quietcount_schema(), through the Drupal
 * database API: table prefixes and every database Drupal supports work as
 * for any other module.
 */
final class DrupalStorage implements StorageInterface {

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function increment(string $key, string $day, bool $unique): void {
    $visitors = $unique ? 1 : 0;

    // The update is a single SQL expression, so two simultaneous hits cannot
    // overwrite each other.
    $this->database->merge('quietcount_daily')
      ->keys(['page_key' => $key, 'day' => $day])
      ->insertFields([
        'page_key' => $key,
        'day' => $day,
        'views' => 1,
        'visitors' => $visitors,
      ])
      ->expression('views', '[views] + 1')
      ->expression('visitors', '[visitors] + :visitors', [':visitors' => $visitors])
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function markSeen(string $fingerprint, string $day): bool {
    // The primary key decides: of two simultaneous inserts, only one wins.
    try {
      $this->database->insert('quietcount_seen')
        ->fields(['fingerprint' => $fingerprint, 'day' => $day])
        ->execute();
    }
    catch (IntegrityConstraintViolationException) {
      return FALSE;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function salt(string $day): string {
    // Two requests may create the salt at the same time: the first insert
    // wins, and both read back the same value.
    try {
      $this->database->insert('quietcount_salt')
        ->fields(['day' => $day, 'salt' => bin2hex(random_bytes(32))])
        ->execute();
    }
    catch (IntegrityConstraintViolationException) {
      // Already created.
    }

    return (string) $this->database->select('quietcount_salt', 's')
      ->fields('s', ['salt'])
      ->condition('day', $day)
      ->execute()
      ->fetchField();
  }

  /**
   * {@inheritdoc}
   */
  public function purgeBefore(string $day): void {
    foreach (['quietcount_seen', 'quietcount_salt'] as $table) {
      $this->database->delete($table)
        ->condition('day', $day, '<')
        ->execute();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function stats(string $key, ?string $from = NULL, ?string $to = NULL): PageStats {
    $query = $this->database->select('quietcount_daily', 'd')
      ->condition('page_key', $key);
    $query->addExpression('COALESCE(SUM([views]), 0)', 'views');
    $query->addExpression('COALESCE(SUM([visitors]), 0)', 'visitors');
    $this->limitToPeriod($query, $from, $to);
    $row = $query->execute()->fetchAssoc();

    return new PageStats($key, (int) $row['views'], (int) $row['visitors']);
  }

  /**
   * {@inheritdoc}
   */
  public function top(int $limit, ?string $from = NULL, ?string $to = NULL): array {
    if ($limit <= 0) {
      return [];
    }

    $query = $this->database->select('quietcount_daily', 'd')
      ->fields('d', ['page_key'])
      ->groupBy('page_key')
      ->orderBy('views', 'DESC')
      ->orderBy('page_key')
      ->range(0, $limit);
    $query->addExpression('SUM([views])', 'views');
    $query->addExpression('SUM([visitors])', 'visitors');
    $this->limitToPeriod($query, $from, $to);

    $top = [];
    foreach ($query->execute() as $row) {
      $top[] = new PageStats((string) $row->page_key, (int) $row->views, (int) $row->visitors);
    }

    return $top;
  }

  /**
   * Keeps only the days between $from and $to, inclusive.
   */
  private function limitToPeriod(SelectInterface $query, ?string $from, ?string $to): void {
    if ($from !== NULL) {
      $query->condition('day', $from, '>=');
    }
    if ($to !== NULL) {
      $query->condition('day', $to, '<=');
    }
  }

}
