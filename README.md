# Quietcount

Cookieless, privacy-friendly page view statistics for Drupal.

Quietcount counts the **views** and **unique visitors** of each page, without cookies and without storing personal data. The numbers stay in your own database: no third-party service, no tracking script from elsewhere.

It is built on the [quietcount](https://github.com/jules-mahounou/quietcount) PHP library.

## Features

- A report of the most viewed pages, in **Reports › Page views**, for today, the last 7 or 30 days, or all time.
- Pages served from a cache are counted: a small script sends the view once the page is loaded.
- Content is counted as `node:12` rather than by URL, so its statistics survive a change of alias.
- Not counted: administration and error pages, robots, and users with the permission *Not counted in page views*.
- Nothing to configure: the module works as soon as it is enabled.

## How visitors are recognised

A visitor is recognised during one day only, by a hash of a random daily value, their IP address, their browser and the page. Neither the IP address nor the browser is stored. Cron deletes the daily value of the past days, after which nobody can recompute the hashes: a visitor cannot be followed from one day to the next, nor from one page to another.

Only the totals per page and per day are kept.

## Requirements

- Drupal 11.1 or later
- Cron running at least once a day

## Installation

```bash
composer require drupal/quietcount
drush pm:install quietcount
```

## Permissions

- **View page view statistics**: access to the report.
- **Not counted in page views**: give it to editors and administrators, whose visits would distort the statistics.

## Maintainers

- Jules TODJINOU — [jules-mahounou](https://github.com/jules-mahounou)
