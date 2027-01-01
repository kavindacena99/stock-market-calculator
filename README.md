# Folio | Personal stock portfolio

Laravel 13, Blade, Tailwind, MySQL and LKR. All dates and manual observations use Asia/Colombo. Each owner has one ledger. There is no public registration.

## Windows setup (PowerShell)

Install PHP 8.4+ with BCMath (BcMath Number), PDO MySQL, OpenSSL, mbstring, ctype, DOM, XML, fileinfo, filter, session and tokenizer. Use PHP 8.5 or 8.6 with the locked dependencies. Install Composer 2, Node 22.12+ with npm and MySQL 8.4+ with InnoDB. Enable PDO SQLite for in-memory tests.

From the project directory:

~~~powershell
php -v
php -m
composer install
npm ci --ignore-scripts
npm run build
if (!(Test-Path .env)) { Copy-Item .env.example .env }
notepad .env
~~~

Preserve an existing APP_KEY. Run `php artisan key:generate` once for a blank key. Keep .env private. Set APP_DEBUG=false for personal data. Check the existing .env because Laravel defaults to SQLite on some installations.

Use an empty database. In the MySQL client (`mysql -u root -p`), substitute a new private password for the placeholder:

~~~sql
CREATE DATABASE stock_portfolio CHARACTER SET utf8mb4;
CREATE USER 'portfolio'@'localhost' IDENTIFIED BY '<choose-password>';
GRANT ALL ON stock_portfolio.* TO 'portfolio'@'localhost';
~~~

Use the actual local port, credentials and schema in .env. Clear any conflicting DB_URL.

~~~ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=stock_portfolio
DB_USERNAME=portfolio
DB_PASSWORD="<choose-password>"
~~~

~~~powershell
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan owner:create
php artisan serve --host=127.0.0.1
~~~

A new empty schema may report a missing migration table on the status check. The migrate command creates it. Open http://127.0.0.1:8000 and sign in with the email and password entered interactively. Use npm run dev in another terminal for asset development.

## Daily use

Add a symbol including its share class under Securities. Enter each completed execution separately via Add trade. Same-day order follows sequence then immutable ID. Settlement and optional execution time are informational. Select a transaction for its fee items, corrections or voiding. A user-row lock serializes writes. Historical corrections replay the full active ledger before commit and record both versions in audits. A failed replay rolls back the write.

Prices stores manual observations. Latest observed time wins with ID breaking ties. The comparison bars use a separate scale for each symbol, relative to the larger of cost and market value. Unpriced holdings contribute cost only. Valuations exclude their unknown results. Old observations stay visible with their age. Closed positions retain cumulative realized gains. Exports include all matching records across pages. Import symbols and references as text when opening CSV.

## Calculations

Prices use DECIMAL(18,6), currency DECIMAL(24,2) and the estimated sale percentage DECIMAL(8,4). PHP BCMath rounds positive contract amounts and individual components half up to cents. Choose a total or the breakdown. Estimated historical charges remain fixed until edited. Set the illustrative 1.12% to your broker's estimate in Settings.

Buys add gross plus fees to cost. A sale allocates remaining cost times shares sold divided by shares held at 16 decimal places, with all residual cost assigned on closure. Net proceeds less allocated cost give realized P/L. Reopening starts a fresh average. Aggregates use unrounded basis before rounding to cents. Market value less remaining cost gives unrealized P/L before estimated charges. Subtract estimated selling charges for liquidation value and after-fee P/L. Percentage uses remaining cost. Combined trading P/L adds all realized results to priced after-fee unrealized results. Recorded fees are already included.

This personal accounting method excludes cash flows, dividends, splits, rights and other corporate actions. Affected positions need explicit corporate action support for accurate results.

## Tests

Build assets first. Run `php vendor/bin/phpunit` for SQLite in memory. The concurrency check requires MySQL. Create a dedicated empty ledger_test schema and grant a separate test account access only to that database. In a separate PowerShell session use:

~~~powershell
$env:DB_CONNECTION='mysql'
$env:DB_HOST='127.0.0.1'
$env:DB_PORT='3306'
$env:DB_DATABASE='ledger_test'
$env:DB_USERNAME='portfolio_test'
$env:DB_PASSWORD=Read-Host -MaskInput 'Test database password'
php vendor/bin/phpunit
~~~

Use PowerShell 7 for MaskInput. The tests migrate the isolated database and use synthetic records. The lock test checks a second connection during a sale and rechecks the competing sale after commit.

## Backup

Before updates and regularly, run `mysqldump -u portfolio -p --single-transaction --no-tablespaces --result-file=folio-backup.sql stock_portfolio` from a private backup folder outside the repository. Use a new dated filename each time. Store backups encrypted and keep the app key separately. Verify restores using a new empty database and the MySQL client's SOURCE command. Avoid migrate:fresh on a working database.
