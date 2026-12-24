# ImmoCity

ImmoCity is a PHP and MySQL real-estate listing platform for the Moroccan market. The interface is in French.

## Features

- Browse and search property listings.
- User registration, login, and role-based dashboards.
- Publish and manage property listings.
- Favorites, messaging, visit requests, and notifications.
- Profile management and administrative moderation/statistics pages.

## Requirements

- Apache with PHP enabled.
- PHP with the PDO MySQL extension.
- MySQL or MariaDB.
- Internet access to load Font Awesome from its CDN.

## Setup

1. Clone this repository into a local project directory.
2. Configure an Apache virtual host whose document root points to the project directory. The application uses root-relative URLs, so it should be served from the web site's root rather than a nested URL path unless those paths are adjusted.
3. Import `database/schema.sql` using phpMyAdmin or the MySQL command-line client. It creates the `immocity` database and its tables, constraints, and triggers; it contains no user records or seed data.
4. Update the connection settings in `config/database.php` for your local database. Do not use a privileged or passwordless database account on a production server.
5. Open the virtual host URL in a browser.

## Project structure

- `api/` — JSON endpoints.
- `assets/` — stylesheets, JavaScript, and images.
- `config/` — database connection.
- `database/schema.sql` — sanitized database structure only.
- `includes/` — shared layout and helper functions.
- `pages/` — authentication, listings, dashboards, and other application pages.

## Data and credentials

Local database dumps, credential spreadsheets, and `.env` files are excluded by `.gitignore`. Do not commit real credentials, personal information, or production database exports to this public repository.
