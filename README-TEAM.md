# Moodle 5.3 clean source snapshot

This repository contains the Moodle 5.3 source tree prepared for team development.

## Security and setup

- `config.php` and machine-specific configuration backups are intentionally excluded. Create a local `config.php` from `config-dist.php` and supply your own database credentials.
- The Moodle data directory and database are not included. Install a fresh local database or use a separately prepared anonymized test database.
- Do not commit credentials, database dumps, Moodle data files, or real user exports.
- This is a source snapshot, not a production deployment package. Review Moodle's `INSTALL.txt` and `config-dist.php` before installing.

The custom department dashboard plugin is also available in the separate `moodle-deptdashboard` repository.
