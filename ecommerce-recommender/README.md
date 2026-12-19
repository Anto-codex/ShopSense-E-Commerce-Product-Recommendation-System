# ShopSense: E-Commerce Product Recommendation System

A shopping website that helps customers find the right product quickly.

- **Recommendations** based on the customer's chosen interests, the categories they browse, and
  the prices they look at. Guests get recommendations too.
- **AI search in plain language**: "running shoes under 3000", "budget laptop for students".
  Works with a **local Ollama model** or a **hosted API key**, and falls back to keyword search if the AI is off.
- Built with the stack from the proposal: **HTML, CSS, JavaScript, PHP, MySQL, VS Code, XAMPP**.

## What is inside

```
ecommerce-recommender/
├── index.php             Home: AI search, recommendations, browse by category
├── product.php           Product page + similar products (records the view)
├── register.php / login.php / logout.php / preferences.php
├── setup.php             One-click installer (database + sample data)
├── status.php            Health check for PHP, MySQL and the AI service
├── api/search.php        JSON search endpoint used by the page
├── includes/             Backend logic
│   ├── recommender.php   Recommendation scoring + similar products
│   ├── ai.php            AI client (Ollama / OpenAI-compatible)
│   ├── search.php        Query understanding + SQL search + fallback
│   └── db.php, auth.php, helpers.php, bootstrap.php, header.php, footer.php
├── assets/               style.css, app.js
├── database/             schema.sql, seed.sql (9 categories, 52 products, demo user)
├── config.php            All settings (database, AI) in one place
├── Dockerfile, docker-compose.yml, .env.example
├── docs/AI_INTEGRATION.md
└── CHECKLIST.md          Feature list, test steps, deployment checklist
```

## 1. Run it on your computer (XAMPP, about 5 minutes)

1. Install **XAMPP** (https://www.apachefriends.org). PHP 7.4 or newer is required (current XAMPP is fine).
2. Open the XAMPP Control Panel and **start Apache and MySQL**.
3. Copy the whole project folder into `C:\xampp\htdocs\` and name it `ecommerce-recommender`
   (Mac/Linux XAMPP: `htdocs` inside the XAMPP folder).
4. Open **http://localhost/ecommerce-recommender/setup.php** and click **Install now**.
   This creates the database, tables and sample data. No manual SQL needed.
5. Open **http://localhost/ecommerce-recommender/** and try it.
   Demo login: `demo@shopsense.test` / `demo123`.
6. Open **status.php** to confirm everything is green (AI may be yellow until you do step 7).

Default XAMPP database settings (user `root`, empty password) are already in `config.php`.
If your MySQL has a password, edit `db` > `pass` in `config.php`.

**Prefer phpMyAdmin?** Create a database named `ecommerce_recommender`, then import
`database/schema.sql` followed by `database/seed.sql`.

## 2. Turn on the AI search (optional but recommended)

The store works without AI (keyword search). For smarter search:

**Local and free (Ollama)**
```
1. Install Ollama: https://ollama.com
2. ollama pull llama3.2:3b
3. Refresh status.php: "AI connection" turns green. Done, no config change needed.
```

**Hosted API key**: edit `config.php` (`ai` section) or set environment variables:
```
AI_PROVIDER=openai
AI_BASE_URL=https://api.openai.com/v1
AI_MODEL=gpt-4o-mini
AI_API_KEY=your_key_here
```
**No AI:** `AI_PROVIDER=none`.
Full comparison and troubleshooting: [docs/AI_INTEGRATION.md](docs/AI_INTEGRATION.md).

## 3. Deploy

### Option A: Docker (easiest, includes MySQL)
```bash
docker compose up -d --build
# open http://localhost:8080
```
The database is created and filled automatically. For AI:
- Ollama on your host machine: works by default (`host.docker.internal`).
- Ollama inside Docker: `cp .env.example .env`, set `AI_BASE_URL=http://ollama:11434/v1`, then
  `docker compose --profile ollama up -d --build` and `docker compose exec ollama ollama pull llama3.2:3b`.
- Hosted API: put `AI_PROVIDER`, `AI_BASE_URL`, `AI_MODEL`, `AI_API_KEY` in `.env`.

### Option B: Shared PHP hosting (cPanel, Hostinger, InfinityFree and similar)
1. In the hosting panel create a MySQL database and user. Note the host, name, user and password.
2. Upload all project files into `public_html` (or a sub-folder).
3. Edit `config.php` `db` values, or set them as environment variables.
4. Import `database/schema.sql` then `database/seed.sql` in phpMyAdmin (or open `setup.php`).
5. Use `AI_PROVIDER=openai` with a key, or `none`. Ollama on your laptop cannot be reached from a hosting server.
6. Finish with the production checklist below.

### Option C: Your own Ubuntu server
```bash
sudo apt update && sudo apt install -y apache2 php php-mysql php-curl mysql-server unzip
sudo unzip ecommerce-recommender.zip -d /var/www/html/
sudo mysql -e "CREATE DATABASE ecommerce_recommender CHARACTER SET utf8mb4; \
  CREATE USER 'shop'@'localhost' IDENTIFIED BY 'choose_a_password'; \
  GRANT ALL ON ecommerce_recommender.* TO 'shop'@'localhost';"
export DB_USER=shop DB_PASS=choose_a_password   # or edit config.php
```
Open `/ecommerce-recommender/setup.php` once, then secure the site (below). Add HTTPS with Let's Encrypt.

### Production checklist
- Set `APP_DEBUG=0`, `APP_ALLOW_SETUP=0`, `APP_ALLOW_STATUS=0` (or delete `setup.php` and `status.php`).
- Use a strong database password; do not use `root`.
- Keep API keys in environment variables, never in Git.
- Serve over HTTPS.

## How the recommendations work

Every product the shopper has not already viewed gets a score:

| Signal | Points |
|---|---|
| Category picked in "My interests" | +3 |
| Category viewed before (scaled by how often) | up to +2 |
| Price close to what they usually view in that category | +1 |
| Rating | up to +1.5 |
| Popularity (views) | up to +1 |

Each card explains itself ("Because you viewed Audio items"). Guests are tracked by their session,
and their history is attached to their account when they sign up or log in.
"Similar products" on the product page use the same category, shared tags and nearby price.

## Security built in
Prepared SQL statements everywhere, bcrypt password hashing, CSRF tokens on all forms, HTML escaping
on all output, HttpOnly session cookies, session ID reset at login, request size limits on search,
per-visitor AI rate limit, and `.htaccess` rules that block direct access to `includes/` and `database/`.

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database is not ready" | Start MySQL in XAMPP, then open `setup.php` |
| Setup fails with "Access denied" | Check `db` user/password in `config.php` |
| Setup fails with "could not find driver" | Enable `extension=pdo_mysql` in `php.ini`, restart Apache |
| Blank page | Set `APP_DEBUG=1` in `config.php` to see the error |
| Port 80 busy (XAMPP) | Stop Skype/IIS, or change Apache's port and use `http://localhost:8080/...` |
| AI row is yellow on status page | Read the message there; the store still works without AI. See `docs/AI_INTEGRATION.md` |
| Search says "keyword search was used" | The AI was unreachable or too slow; check `status.php` and click "Run test" |

## Possible next steps
Admin panel for adding products, shopping cart and orders, product images upload, "customers also bought"
using order history, and embeddings for semantic search.
