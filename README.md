# 💭 Regret Exchange Platform

A web-based platform where people can share their regrets, life experiences, lessons learned, and advice with others.

## 🚀 Project Overview

Regret Exchange Platform is designed to create a space where people can express their past mistakes and share valuable life lessons.

The platform encourages users to learn from each other's experiences, exchange thoughts, and build a supportive community.

## ✨ Key Features

- User registration and login
- Share personal regrets and experiences
- Explore stories shared by others
- Categorized regret stories
- Comment on shared stories
- User profile management
- Notification system
- Report inappropriate content
- Admin management features
- Privacy-focused story sharing

## 🛠️ Technologies Used

| Technology | Purpose |
|---|---|
| HTML | Website structure |
| CSS | Website styling |
| JavaScript | Interactive elements |
| PHP | Backend development |
| MySQL | Database management |
| XAMPP | Local development environment |

## 📸 Screenshots

Add your project screenshots here.

```md
![Home Page](screenshots/home.png)
![Dashboard](screenshots/dashboard.png)
![Explore Stories](screenshots/explore.png)
```

## ⚙️ Installation & Setup

### Requirements

- XAMPP (or Apache + PHP **8.0+** with `mysqli`, `mbstring`, `openssl`, `gd`, `curl` enabled)
- MySQL 5.7+ / MariaDB 10.3+
- Web Browser

### Steps

1. Clone the repository:

   ```bash
   git clone https://github.com/IamKoushikPaul/-RegretExchangePlatform.git
   ```

2. Move the project folder into:

   ```text
   C:\xampp\htdocs\regret-exchange
   ```

3. Start Apache and MySQL from XAMPP Control Panel.

4. Open phpMyAdmin (`http://localhost/phpmyadmin`) and import **`database_schema.sql`** (creates the `regret_exchange` database, all tables including Feed & Admin Audit Logs, and default categories).

5. Configure local secrets (never commit real credentials):
   - Copy `includes/database.example.php` to `includes/database.php` and fill in your DB credentials (or set `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE` environment variables).
   - Copy `includes/mail_config.example.php` to `includes/mail_config.php`, fill in SMTP credentials, and generate a random `APP_SECRET` (`php -r "echo bin2hex(random_bytes(32));"`).
   - Optionally set `GOOGLE_CLIENT_ID` in `includes/google_config.php` for Google Sign-In.

6. Open the project in your browser:

   ```text
   http://localhost/regret-exchange/
   ```

## 🎯 Project Objectives

- Provide a platform for sharing personal experiences.
- Encourage learning from mistakes.
- Practice full-stack web development.
- Understand PHP and MySQL integration.
- Develop practical database management skills.

## 🔮 Future Improvements

- Improved user experience and interface
- Enhanced privacy controls
- Advanced story filtering and search
- Better community interaction
- Additional security improvements

## 👨‍💻 Author

**Koushik Paul**
**Mustasim Fuad**

CSE Student | Northern University of Bangladesh

[GitHub Profile](https://github.com/IamKoushikPaul)

[Project Repository](https://github.com/IamKoushikPaul/RegretExchangePlatform)

---

⭐ If you find this project interesting, consider giving it a star!
