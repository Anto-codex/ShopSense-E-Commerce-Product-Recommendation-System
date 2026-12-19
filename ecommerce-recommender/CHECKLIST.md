# Project checklist

Legend: **[x]** built and included. "Checked here" tells you how I verified it while building.
Items marked **Verify on your PC** need PHP and MySQL running, which were not available where this was built.

## A. Proposal requirements

| Requirement from the abstract | Status | Where |
|---|---|---|
| Helps customers discover suitable products | [x] | Home page, AI search |
| Based on preferences | [x] | Interests chosen at sign-up / `preferences.php` |
| Based on product categories | [x] | 9 categories, browse filter, category scoring |
| Based on previous selections | [x] | Product views stored for users and guests |
| Displays recommended products | [x] | "Recommended for you" with reasons |
| Makes searching easier | [x] | Plain-language AI search + keyword fallback |
| HTML, CSS, JavaScript, PHP, MySQL, VS Code, XAMPP | [x] | Whole project; open the folder in VS Code |

## B. Features

- [x] Home, product detail, similar products
- [x] Register, login, logout, edit interests
- [x] Guest recommendations (session based), history merged on login
- [x] AI search: Ollama (local) or any OpenAI-compatible API key, automatic fallback to keyword search
- [x] Price parsing ("under 3000", "5k", "between 20000 and 50000"), category and sort detection
- [x] `status.php` diagnostics with a live AI test
- [x] One-click `setup.php` installer, plus SQL files for phpMyAdmin
- [x] Docker and docker-compose (web + MySQL + optional Ollama)
- [x] Security: prepared statements, bcrypt, CSRF, output escaping, rate limit, blocked folders
- [x] Responsive layout, light and dark mode, keyboard focus styles

## C. What was checked while building

| Check | Result |
|---|---|
| JavaScript syntax (`node --check assets/app.js`) | Passed |
| All PHP files: brackets, quotes and `if/foreach/endif` blocks balanced | Passed (structural scan) |
| `seed.sql` loads: 9 categories, 52 products, demo user, no orphan rows | Passed (loaded into SQLite) |
| Search logic (price, category, gender words, fallbacks) on 17 sample queries | Passed (Python port of the PHP logic) |
| Recommendation logic for demo user and new guest | Passed (Python port) |
| Zip extracts cleanly and contains every file | Passed |
| **Running the PHP pages, MySQL schema, Docker build, real Ollama/API call** | **Not run here: verify on your PC with section D** |

## D. Verify on your PC (10 minutes)

Run in order. Every step should behave as described.

1. [ ] Apache and MySQL are green in XAMPP.
2. [ ] `setup.php` > Install now shows "Installation complete" and "52 products".
3. [ ] `status.php`: PHP, PDO MySQL, Database, Tables are green (AI may be yellow).
4. [ ] Home page shows "Popular right now" with 8 cards and a category grid below.
5. [ ] Click a category chip: the grid filters.
6. [ ] Search `phone under 10k`: first result is "Nova Lite Phone 64GB".
7. [ ] Search `women kurti`: Floral Cotton Kurti. Search `zzzz`: a friendly "Nothing matched" message.
8. [ ] Open a product, then go back home: after viewing a few items, recommendations change and say "Because you viewed ...".
9. [ ] Sign up with interests ticked: you land on home with "Recommended for you".
10. [ ] Log out, log in with `demo@shopsense.test` / `demo123`: recommendations show Laptops and Audio.
11. [ ] Wrong password shows "Email or password is incorrect."
12. [ ] AI on: install Ollama and the model, refresh `status.php`, click **Run test**: Mode "AI search".
13. [ ] Try `cheap running shoes for women under 3000`: badge shows "AI search" and filters are listed.
14. [ ] Stop Ollama and search again: results still appear with a note that keyword search was used.
15. [ ] (Docker) `docker compose up -d --build`, open http://localhost:8080, repeat steps 4 to 7.

## E. Before going public

- [ ] `APP_DEBUG=0`, `APP_ALLOW_SETUP=0`, `APP_ALLOW_STATUS=0`
- [ ] Database user is not `root`; strong password
- [ ] API key stored in environment variables only
- [ ] HTTPS enabled
- [ ] Database backup scheduled
