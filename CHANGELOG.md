# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Nothing yet

### Changed
- Nothing yet

### Deprecated
- Nothing yet

### Removed
- Nothing yet

### Fixed
- Icons are missing after PJAX navigation from pages that plugins serve through `scp/ajax.php`

### Security
- Nothing yet

## [1.1.0] - 2026-12-24

### Added
- Renamed, additional and translated priorities get an icon, the plugin reads them from osTicket

### Changed
- PHP 8.2, 8.3 or 8.4 is required, the versions osTicket 1.18.2 to 1.18.5 support
- The urgency of a priority selects its level and color, no longer its name
- The circle is 16px instead of 12px to make room for the symbol
- Each priority level has its own symbol, so priorities can be told apart without color
- The tooltip also opens with the keyboard, Escape closes it
- Allow only one plugin instance, osTicket no longer offers to add another one
- Load the assets only on pages of the Staff Control Panel
- Read the priority columns of ticket queues from osTicket
- Custom form fields of the type "Priority Level" are shown as text
- The preview in the queue editor shows the priority as text

### Fixed
- `LICENSE` contains the full text of the GPL-2.0
- The settings reject invalid colors with a message. Icons with an invalid color saved earlier have the default color. Correct or empty this color before you save other settings
- The pulse of emergency priorities uses the configured color
- Screen readers read the name of a priority once
- Text on badges is readable on every configured color
- The settings "Show Tooltips" and "Icon Style" take effect. Installations of 1.0.3 or older usually have "Show Tooltips" saved as off, so the tooltips disappear after the update. To get them back, enable the setting and save
- Show the icons right after installing and activating the plugin. Where the icons were never switched on, open the plugin instance, enable "Enable Priority Icons" and "Show Tooltips" and save
- Leave attachments, exports and other downloads unchanged, large files download again
- Replace priority names only in priority fields, other columns, editors and dropdowns keep their text
- Remove the cell color when a ticket gets a priority without an icon

### Removed
- The CSS variables `--priority-emergency`, `--priority-high`, `--priority-normal` and `--priority-low`. Set the colors in the plugin settings

## [1.0.3] - 2026-02-03

### Changed
- rewrite tests for ob_start()-based asset injection
- add GitHub Actions CI pipeline and update .gitignore

### Fixed
- drop PHP 8.1 from matrix and disable coverage in CI
- use composer update for multi-PHP version compatibility

## [1.0.2] - 2026-02-03

### Added
- add priority color tint to table cell backgrounds

### Changed
- reset of version in plugin.php
- center priority icons vertically in table cells

### Fixed
- override osTicket inline background-color on inner div
- resolve infinite DOM recursion and config colors not applied
- use admin-configured colors instead of hardcoded defaults
- escape */ in docblock that prematurely closed the comment
- use ob_start() for asset injection instead of addExtraHeader
- replace Signal-based injection with inline addExtraHeader

## [1.0.1] - 2026-02-03

### Added
- Add German priority name support (Niedrig, Normal, Hoch, Notfall)

### Changed
- update changelog for unreleased changes and add version links

### Fixed
- remove class filter from Signal::connect causing handler to never fire
- Use dynamic plugin directory path instead of hardcoded
- Load config.php explicitly to make PriorityIconsConfig available
- Add isSingleton() and enable() methods for instance creation
- Remove enable() method - not needed for simple plugins
- Remove type declaration from config_class property

## [1.0.0] - 2026-01-22

### Added
- Initial release of Priority Icons plugin
- Signal-based CSS/JS injection via `apps.scp`
- Visual priority indicators for Emergency, High, Normal, Low
- Color-coded icons with Bootstrap-inspired palette
- CSS-only tooltips showing priority name on hover
- Pulsing animation for Emergency tickets
- Admin configuration for colors and styles
- Three icon styles: Circle, Badge, Dot
- PJAX-compatible DOM scanning
- MutationObserver for dynamic content
- Debounced replacements for performance
- Cache-busting via file modification time
- Screen reader accessibility support
- `prefers-reduced-motion` support
- Print stylesheet support
- Dark mode preparation
- Comprehensive PHPUnit test suite (77 tests)
- Full documentation (README, ARCHITECTURE, CODE_REVIEW)

### Security
- XSS prevention via `Format::htmlchars()` and `JSON_HEX_TAG`
- PHP execution blocked in assets directory
- No database interactions
- No user input processing

### Technical
- PHP 8.1+ with strict types
- ES6+ JavaScript with IIFE pattern
- CSS Custom Properties for theming
- BEM naming convention
- TreeWalker API for efficient DOM scanning

[Unreleased]: https://github.com/markus-michalski/osticket-priority-icons/compare/v1.1.0...HEAD
[1.0.3]: https://github.com/markus-michalski/osticket-priority-icons/releases/tag/v1.0.3
[1.0.2]: https://github.com/markus-michalski/osticket-priority-icons/releases/tag/v1.0.2
[1.0.1]: https://github.com/markus-michalski/osticket-priority-icons/releases/tag/v1.0.1
[1.0.0]: https://github.com/markus-michalski/osticket-priority-icons/releases/tag/v1.0.0
[1.1.0]: https://github.com/markus-michalski/osticket-priority-icons/releases/tag/v1.1.0
