# ECHO — AI Digital Memory Companion

ECHO is a personal PHP/MySQL document and memory workspace designed to run on XAMPP. It combines document storage and smart search with local and hosted AI summarization, vision analysis, file conversion tools, media playback, email OTP authentication, and a built-in assistant chatbot.

> **Important Note on Repository Contents**
>
> This repository was initialized directly from the uploaded `ECHO.zip` archive. The following items were **not** present in that archive and should be restored from your local XAMPP workspace if you want to run the complete application:
> - Root-level PHP entry pages referenced by `includes/header.php` and `includes/sidebar.php` (e.g., `index.php`, `dashboard.php`, `documents.php`, `trash.php`, `camera.php`, `camera-gallery.php`, `photo-intelligence.php`, `media-player.php`, `music.php`, `railway-services.php`, `upload.php`, `search.php`, `image-resizer.php`, `frame-fixer.php`, `pdf-converter.php`, `microsoft-file-converter.php`, `file-compressor.php`, `profile.php`, `settings.php`, `login.php`, `logout.php`, `register.php`, `verify-email.php`, `forgot-password.php`, `reset-password.php`, `document-view.php`, `document-download.php`, `document-preview.php`).
> - `composer.json` / `composer.lock`, root `.htaccess`, and `assets/echo-mark.svg`.
>
> In addition, large bundled binaries (`private-tools/LibreOfficePortable/`, `private-tools/Ghostscript/`), `vendor/`, `uploads/`, logs, session files, and timestamped backup directories (including a local SQL dump containing user data) are intentionally excluded via `.gitignore`.

## Features

- **Document Management & Smart Search**: Category suggestion (`includes/categorize.php`), PDO/MySQL persistence with soft-delete Trash support, CSRF protection, active session tracking, and rate limiting (`includes/database.php`).
- **AI Summarization & Document Q&A**:
  - Local extractive summarization (`includes/summarization.php`).
  - Local chunked summarization via Ollama (`includes/ollama-ai.php`).
  - Hosted AI summarization and passage selection via Groq (`includes/groq-ai.php`).
- **Photo Intelligence**: Local vision analysis using Ollama (`granite3.2-vision:2b`, `includes/ollama-vision.php`).
- **File Conversion & Tools**: Authenticated PDF, image, Office/OpenDocument conversion, compression, and LibreOffice UNO helper script (`includes/file-tools.php`, `private-tools/universal-converter.py`).
- **Email OTP Verification**: SMTP email delivery via PHPMailer (`includes/mail.php`).
- **Music & Media**: Media range streaming (`includes/media.php`), music player UI with background/remote playback controls (`js/music.js`, `js/music-background-player.js`, `js/music-remote.js`), and optional music database migration (`database/music_migration.sql`).
- **Built-in Chatbot**: Local FAQ engine and Ollama-backed assistant UI (`chatbot/`).
- **Camera & Image Utilities**: Camera capture, document preview controls, and frame fixer UI (`js/camera.js`, `js/frame-fixer.js`, `js/document-preview-controls.js`).

## Tech Stack

- **Backend**: PHP 8+ (PDO, MySQL, cURL, ZipArchive, Fileinfo, GD/mbstring)
- **Database**: MySQL / MariaDB (`utf8mb4`, InnoDB)
- **Frontend**: HTML5, CSS3, Vanilla JavaScript
- **Automation / Document Helper**: Python 3 with LibreOffice UNO (`private-tools/universal-converter.py`)
- **Composer Dependencies** (originally installed in `vendor/`):
  - `laminas/laminas-escaper` (`2.18.0`)
  - `phpmailer/phpmailer` (`v7.1.1`)
  - `phpoffice/phpword` (`1.1.0`)
  - `smalot/pdfparser` (`v2.12.5`)
  - `symfony/polyfill-mbstring` (`v1.43.0`)
- **Optional External Tools / Services**:
  - [Ollama](https://ollama.com/) (local LLM and `granite3.2-vision:2b`)
  - [Groq API](https://console.groq.com/) (hosted AI summaries/Q&A)
  - LibreOffice, Ghostscript, Tesseract OCR, and Poppler (for document conversion & OCR)

## Project Structure

```text
ECHO/
├── chatbot/                    # Assistant widget CSS/JS, FAQ logic, and response handler
├── css/                        # Page and component stylesheets
├── database/
│   ├── .htaccess               # Denies direct web access
│   ├── echo.sql                # Base database schema and default categories
│   ├── music_migration.sql     # Optional Music integration tables
│   └── music_rollback.sql      # Rollback script for Music tables
├── includes/                   # Core PHP libraries (DB, auth, AI, mail, media, file tools, layout)
├── js/                         # Client-side JavaScript modules
├── log/                        # Runtime log directory (contents ignored; .htaccess kept)
├── private-tools/
│   ├── .htaccess               # Denies direct web access
│   └── universal-converter.py  # LibreOffice UNO document converter helper
├── tests/                      # Standalone PHP verification scripts
├── uploads/                    # User upload storage (contents ignored; .htaccess kept)
├── .gitignore
├── LICENSE
└── README.md
```

## Local Setup (XAMPP)

1. **Install prerequisites**: XAMPP (Apache, PHP 8+, MySQL), Composer, and optionally Ollama, LibreOffice, Ghostscript, Tesseract OCR, and Poppler.
2. **Place project**: Clone or copy this repository into your XAMPP `htdocs/ECHO` directory (and add the missing root-level PHP pages/assets if deploying the full app).
3. **Install PHP dependencies** (when restoring `composer.json`, or run directly):
   ```bash
   composer require laminas/laminas-escaper:^2.18 phpmailer/phpmailer:^7.1 phpoffice/phpword:^1.1 smalot/pdfparser:^2.12 symfony/polyfill-mbstring:^1.43
   ```
4. **Configure the database**:
   - Start Apache and MySQL in XAMPP.
   - Import `database/echo.sql` into MySQL (creates the `echo_db` database and tables).
   - Optionally import `database/music_migration.sql` for Music integration tables.
   - Update database credentials in `includes/database.php` if your MySQL user/password differs from the default local XAMPP settings (`127.0.0.1`, `root`, empty password).
5. **Configure environment variables** (set via Apache `SetEnv` or OS environment variables, then restart Apache):

   | Variable | Required | Default / Purpose |
   | --- | --- | --- |
   | `ECHO_GROQ_API_KEY` | Optional | API key for hosted Groq AI features |
   | `ECHO_GROQ_MODEL` | Optional | Default: `openai/gpt-oss-20b` |
   | `ECHO_SMTP_USERNAME` | For OTP mail | Sender SMTP email address |
   | `ECHO_SMTP_PASSWORD` | For OTP mail | Sender SMTP password / app password |
   | `ECHO_SMTP_HOST` | Optional | Default: `smtp.gmail.com` |
   | `ECHO_SMTP_PORT` | Optional | Default: `587` |
   | `ECHO_SMTP_FROM_NAME` | Optional | Default: `ECHO` |
   | `ECHO_OLLAMA_NUM_THREAD` | Optional | CPU thread count for local Ollama requests |
   | `ECHO_LIBREOFFICE_PATH` | Optional | Path to LibreOffice executable |
   | `ECHO_GHOSTSCRIPT_PATH` | Optional | Path to Ghostscript executable |
   | `ECHO_TESSERACT_PATH` | Optional | Path to Tesseract OCR executable |
   | `ECHO_TESSERACT_LANG` | Optional | Default: `eng` |
   | `ECHO_POPPLER_PATH` | Optional | Path to Poppler utilities |

6. **Verify file permissions**: Ensure `uploads/` and `log/` are writable by Apache.

## Tests

Standalone PHP test scripts are included under `tests/` and can be executed from the command line:

```bash
php tests/categorize-test.php
php tests/echo-faq-test.php
php tests/media-range-test.php
php tests/process-runner-test.php
php tests/summarization-test.php
```

## Security Notes

- Never commit `.env` files, API keys, SMTP credentials, database dumps, session files, or user uploads.
- `includes/.htaccess`, `database/.htaccess`, `log/.htaccess`, `private-tools/.htaccess`, and `uploads/.htaccess` restrict direct web access under Apache.
- Review `chatbot/` for duplicate legacy files (`*copy*.php`, `*copy*.js`) before deploying to production.

## License

This project is licensed under the [MIT License](LICENSE).
