<?php

declare(strict_types=1);

namespace Drupal\quietcount\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\quietcount\SiteClock;
use Quietcount\Counter;
use Quietcount\Hit;
use Quietcount\KeySigner;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives the page views sent by the beacon.
 */
final class HitController extends ControllerBase {

  public function __construct(
    private readonly Counter $counter,
    private readonly KeySigner $keySigner,
    private readonly SiteClock $clock,
  ) {}

  /**
   * Counts one view of the page whose signed key is posted.
   */
  public function record(Request $request): Response {
    $key = (string) $request->request->get('key', '');
    $signature = (string) $request->request->get('signature', '');

    // Only keys signed by this site are accepted, so nobody can fill the
    // statistics with made-up pages.
    if (!$this->keySigner->verify($key, $signature)) {
      return new Response('', Response::HTTP_BAD_REQUEST);
    }

    if (!$this->currentUser()->hasPermission('skip quietcount counting')) {
      $this->counter->record(new Hit(
        $key,
        (string) $request->getClientIp(),
        (string) $request->headers->get('User-Agent', ''),
        $this->clock->now(),
      ));
    }

    return new Response('', Response::HTTP_NO_CONTENT);
  }

}
