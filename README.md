# Woo Price Change Guard

## Problem

A wrong price, a bad CSV import, or a staff mistake can sell products at a loss for days before anyone notices.

## Why existing plugins are not enough

Activity log plugins record everything and bury price changes in noise. This plugin watches only price and stock, calculates change percentage, and emails the owner only when the change passes a threshold.

## Features

- Logs regular price, sale price and stock changes with old and new values
- Email alert above a configurable percentage threshold
- Works for admin edits, imports and code changes via post meta hook
- Admin log with product, field, change percent and user
- Settings page with capability check, nonce, sanitization and escaping
- Activation defaults and uninstall cleanup

## Install

1. Copy this folder into `wp-content/plugins/`.
2. Activate it in WordPress admin.
3. Open its settings page under WooCommerce (or Tools for the update checker) and configure it.

Requires WordPress 6.0+ and PHP 7.4+. WooCommerce plugins require WooCommerce 7.0+.

## Interview answer

Why not use a general activity log? Because the owner needs one alert that matters, not thousands of log rows. Focused tools get acted on.

## Status

Smoke tested locally on 30 Dec 2026: PHP 8.3, WordPress 7.2, WooCommerce 11.4.2, SQLite database. Plugin activated cleanly, admin page rendered, and core hook tests passed (29 checks across the five plugins). Not yet tested on a live production store. No client names, results or metrics are claimed. This is original portfolio code by Muhammad Ibrahim.
