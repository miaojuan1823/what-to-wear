# What to Wear?

**Responsive Web-Based Smart Wardrobe and Outfit Planning System**
*Wear what you own. Dress how you want.*

A capstone project that helps users organize their digital wardrobe, create and plan outfits, view weather-informed clothing suggestions, and review garment usage.

## Main features

- **Welcome, authentication and profile:** Register, sign in, manage personal details and profile picture.
- **Digital Wardrobe:** Upload clothing photos; add, edit, delete and search garments; assign weather suitability and multiple colour/occasion tags.
- **My Outfits:** Combine saved garments into reusable outfits.
- **Outfit Planner:** Schedule saved outfits on a calendar and manage eligible plans.
- **Weather Suggestions:** View forecasts and filter wardrobe items with rule-based weather/occasion matching.
- **Usage & Review:** Confirm outfits as worn, view wear history, review monthly usage, and flag underutilized garments.
- **Responsive web design:** Mobile, tablet and desktop interfaces.

## Technology

PHP, MySQL, PDO, Apache (XAMPP), HTML, CSS, JavaScript, Open-Meteo and Geoapify.

## Local setup

1. Install XAMPP and start **Apache** and **MySQL**.
2. Place the project in `C:\xampp\htdocs\CAPSTONEPROJECT`.
3. Create a local MySQL database named `what_to_wear` (configured in `config/database.php`).
4. Import a **schema-only, anonymized database structure** from your project's own database export. A schema export is not included in this cleanup kit.
5. Copy `config/local.example.php` to `config/local.php`. Configure the local MySQL password and your own Geoapify API key.
6. Open `http://localhost/CAPSTONEPROJECT/` in your browser.

> This project was developed and tested locally. Access through local HTTP is not equivalent to secure public hosting; some browser location features require HTTPS.

## Data privacy

Do not publish `config/local.php`, real API keys, database exports containing accounts or responses, or personal clothing/profile/wear photographs. The public repository should contain only source code, non-sensitive example configuration, and deliberately selected demo assets.

## Development and testing

The capstone evaluation recorded 10 smoke, 95 functional, 12 integration, and 9 security test cases passed (126 cases in total). Responsive checks were also conducted on mobile, iPad and desktop. A 15-response exploratory usability questionnaire produced an average of 4.54/5 across 12 usability statements.

These results describe testing conducted for the academic project, not a security certification or guarantee of production readiness.

## Deployment note

The application is not configured as a publicly hardened production deployment. Before exposing it to the internet, review upload storage and access controls, environment-specific configuration, HTTPS, database credentials, backups, and security testing.

## Repository contents

The repository does not include private user uploads, production credentials, or real user records. A database schema-only export is not currently included, so new installations need the schema supplied separately.
