<?php

declare(strict_types=1);

namespace Drupal\quietcount\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\quietcount\SiteClock;
use Quietcount\Counter;
use Quietcount\PageStats;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lists the most viewed pages.
 */
final class ReportController extends ControllerBase {

  /**
   * Number of pages listed.
   */
  private const LIMIT = 50;

  public function __construct(
    private readonly Counter $counter,
    private readonly SiteClock $clock,
  ) {}

  /**
   * Shows the most viewed pages over the chosen period.
   */
  public function report(Request $request): array {
    $periods = [
      'today' => $this->t('Today'),
      '7d' => $this->t('Last 7 days'),
      '30d' => $this->t('Last 30 days'),
      'all' => $this->t('All time'),
    ];
    $period = (string) $request->query->get('period', '30d');
    if (!isset($periods[$period])) {
      $period = '30d';
    }

    $links = [];
    foreach ($periods as $id => $label) {
      $links[$id] = [
        'title' => $label,
        'url' => Url::fromRoute('quietcount.report', [], ['query' => ['period' => $id]]),
        'attributes' => $id === $period ? ['aria-current' => 'page', 'class' => ['is-active']] : [],
      ];
    }

    $rows = [];
    foreach ($this->counter->top(self::LIMIT, $this->firstDay($period)) as $stats) {
      $rows[] = [$this->pageLink($stats), $stats->views, $stats->visitors];
    }

    return [
      'periods' => [
        '#theme' => 'links',
        '#links' => $links,
        '#attributes' => ['class' => ['quietcount-periods', 'inline']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Page'), $this->t('Views'), $this->t('Visitors')],
        '#rows' => $rows,
        '#empty' => $this->t('No page views yet.'),
      ],
      'note' => [
        '#markup' => '<p>' . $this->t('Visitors are counted per day: someone who comes back on three different days counts three times.') . '</p>',
      ],
      // The numbers change with every view.
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Returns the first day of the period, or NULL for all time.
   */
  private function firstDay(string $period): ?\DateTimeImmutable {
    $today = $this->clock->now();

    return match ($period) {
      'today' => $today,
      '7d' => $today->modify('-6 days'),
      '30d' => $today->modify('-29 days'),
      default => NULL,
    };
  }

  /**
   * Links to the counted page, titled with the entity label if there is one.
   */
  private function pageLink(PageStats $stats): Link|string {
    $key = $stats->key;

    if (!str_starts_with($key, '/')) {
      [$entityTypeId, $id] = explode(':', $key, 2) + [1 => ''];
      $entity = $this->entityTypeManager()->hasDefinition($entityTypeId)
        ? $this->entityTypeManager()->getStorage($entityTypeId)->load($id)
        : NULL;

      return $entity?->hasLinkTemplate('canonical')
        ? $entity->toLink()
        : $this->t('@key (deleted)', ['@key' => $key]);
    }

    try {
      return Link::fromTextAndUrl($key, Url::fromUserInput($key));
    }
    catch (\InvalidArgumentException) {
      return $key;
    }
  }

}
