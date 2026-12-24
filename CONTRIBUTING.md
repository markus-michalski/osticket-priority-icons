# Contributing to Priority Icons Plugin

## Development Setup

```bash
git clone https://github.com/markus-michalski/osticket-priority-icons.git
cd osticket-priority-icons
composer install
```

## Requirements

- PHP 8.2, 8.3 or 8.4
- osTicket 1.18.2–1.18.5 (for integration testing)
- Modern browser (ES6+ support)
- Composer

## Code Style

- **Language:** PHP 8.2–8.4, JavaScript (ES6+), CSS
- **PHP Standard:** PSR-12
- **Static Analysis:** PHPStan (`composer analyse`), osTicket classes come from the stubs in `tests/bootstrap.php`
- **Comments:** English
- **Testing:** PHPUnit 11 with PHP 8 attributes (`#[Test]`, `#[CoversClass]`)

## Architecture

```
plugin.php                          # Plugin metadata
class.PriorityIconsPlugin.php      # Main plugin class
config.php                         # Configuration form
assets/
  priority-icons.css               # Color-coded icons, animations, tooltips
  priority-icons.js                # PJAX-compatible JavaScript
```

### Key Design Decisions

- Tooltips are drawn with CSS, JavaScript only closes them with Escape
- Pulsing animation for Emergency priority
- Priorities can be told apart without color, screen readers get the name once
- Zero core file modifications

## Testing

```bash
# Run all tests
./vendor/bin/phpunit

# JavaScript tests (Node.js 20.19 or higher)
npm ci
npm test

# Static analysis
composer analyse
```

## CI

GitHub Actions on push/PR to main: PHPUnit and PHPStan on PHP 8.2, 8.3 and 8.4, the JavaScript tests on Node.js 20 and 24, and a check of the package files.

## Commits

Use [Conventional Commits](https://www.conventionalcommits.org/):

```
feat: add new feature
fix: correct a bug
docs: update documentation
refactor: restructure code
test: add or modify tests
```

## Pull Requests

1. Create a feature branch from `main`
2. Make your changes
3. Ensure all tests and PHPStan pass
4. Open a PR with a clear description

## License

GPL-2.0-or-later, compatible with osTicket core.
