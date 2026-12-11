<?php

declare(strict_types=1);

namespace Drupal\quietcount;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Quietcount\Counter;

/**
 * Gives the key under which the current page is counted.
 */
final class PageKeyResolver {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly CurrentPathStack $currentPath,
    private readonly AdminContext $adminContext,
  ) {}

  /**
   * Returns the key of the current page, or NULL if it is not counted.
   *
   * The page of an entity is counted as "node:12", so its statistics survive
   * a change of its URL alias. Other pages are counted under their internal
   * path. Administration and error pages are not counted.
   */
  public function resolve(): ?string {
    $routeName = $this->routeMatch->getRouteName();
    if ($routeName === NULL
      || str_starts_with($routeName, 'system.4')
      || $this->adminContext->isAdminRoute()) {
      return NULL;
    }

    $key = $this->currentPath->getPath();
    if (preg_match('/^entity\.(\w+)\.canonical$/', $routeName, $matches)) {
      $entity = $this->routeMatch->getParameter($matches[1]);
      if ($entity instanceof EntityInterface) {
        $key = $entity->getEntityTypeId() . ':' . $entity->id();
      }
    }

    return Counter::isValidKey($key) ? $key : NULL;
  }

}
