# 🧭 WorkConnect: AI-Powered Job Portal for Valenzuela City

WorkConnect is a localized, proactive job portal designed for the residents of Valenzuela City. Unlike traditional job boards, this platform features an AI Career Compass (powered by Google Gemini) that analyzes a jobseeker's skills, education, and certifications to generate a realistic, 5-year career trajectory specifically tailored to the local industrial and IT market.

## 🚀 Built With
* **Backend:** Native PHP 8+
* **Frontend:** HTML5, CSS3, JavaScript (Vanilla)
* **Database:** MySQL
* **AI Integration:** Google Gemini 2.5 Flash API

---

## ⚙️ Installation & Setup Guide

Follow these steps to run the WorkConnect system on your local machine.

### 1. Prerequisites
Make sure you have a local server environment installed (such as **XAMPP**, **Laragon**, or **WampServer**) that supports PHP and MySQL.

### 2. Clone the Repository
Open your terminal and clone this project into your local server's root directory (e.g., `C:\xampp\htdocs` or `C:\laragon\www`).
```bash
git clone https://github.com/Justin-Angelo-Dizon/WorkConnect2.git
cd WorkConnect
3. Database Setup
Open your browser and go to http://localhost/phpmyadmin.

Create a new database named exactly: workconnect_db

Click on the Import tab.

Choose the workconnect_db_schema.sql file located in the root folder of this project and click Import to build the tables.

4. Environment Variables (.env)
This system uses a hidden .env file to protect sensitive API keys and database passwords.

In the root folder, duplicate the .env.example file and rename the copy to .env.

Open the new .env file in your code editor.

Update the credentials with your local setup and your actual API keys:

Ini, TOML
DB_USER="root"
DB_PASS=""
DB_NAME="workconnect_db"
GEMINI_API_KEY="insert_your_actual_api_key_here"
MAIL_PASSWORD="insert_your_gmail_app_password_here"
(Note: Never upload your real .env file to GitHub!)

5. Run the Application
Start Apache and MySQL from your XAMPP/Laragon control panel.

Open your web browser and navigate to: http://localhost/WorkConnect

You should now see the login screen!

🛡️ Security Features
Mandatory Business Verification: Employers must submit DTI/SEC permits, which are manually reviewed by an Admin before they can post jobs.

Anti-Hoarding Logic: Jobseekers are limited to a maximum number of pending applications to prevent spam.

Prepared Statements: All SQL queries are secured against SQL Injection.

Encrypted Passwords: Passwords are mathematically hashed using BCRYPT before entering the database.