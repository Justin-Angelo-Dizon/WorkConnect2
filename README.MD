🧭 WorkConnect: AI-Powered Job Portal for Valenzuela City
WorkConnect is a localized, proactive job portal designed for the residents of Valenzuela City. Unlike traditional job boards, this platform features an AI Career Compass (powered by Google Gemini) that analyzes a jobseeker's skills, education, and certifications to generate a realistic, 5-year career trajectory specifically tailored to the local industrial and IT market.

🚀 Built With
Backend: Native PHP 8+

Frontend: HTML5, CSS3, JavaScript (Vanilla)

Database: MySQL

AI Integration: Google Gemini 2.5 Flash API

⚙️ Installation & Setup Guide
Follow these steps to run the WorkConnect system on your local machine.

1. Prerequisites
Make sure you have a local server environment installed (such as XAMPP, Laragon, or WampServer) that supports PHP and MySQL.

2. Clone the Repository
Open your terminal and clone this project into your local server's root directory (e.g., C:\xampp\htdocs or C:\laragon\www).

Bash
git clone https://github.com/Justin-Angelo-Dizon/WorkConnect2.git
cd WorkConnect
3. Database Setup
1.Open your browser and go to http://localhost/phpmyadmin.

2.Create a new database named exactly: workconnect_db

3.Click on the Import tab.

4.Choose the workconnect_db_schema.sql file located in the root folder of this project and click Import to build the tables.

4. Environment Variables (.env)
1.This system uses a hidden .env file to protect sensitive API keys and database passwords.

2.In the root folder, duplicate the .env.example file and rename the copy to .env.

3.Open the new .env file in your code editor.

4.Update the credentials with your local setup:

Ini, TOML

DB_USER="root"
DB_PASS=""
DB_NAME="workconnect_db"
GEMINI_API_KEY="insert_your_actual_api_key_here"
MAIL_USERNAME="your_email@gmail.com"
MAIL_PASSWORD="insert_your_gmail_app_password_here"
(Note: Never upload your real .env file to GitHub!)

5. Obtaining Your API & Mail Keys
To ensure the AI Career Compass and Email OTP features work correctly on your local machine, you must generate your own credentials.

A. How to get a Google Gemini API Key:

1.Go to Google AI Studio.

2.Sign in with your Google account.

3.Click on Get API key in the left sidebar.

4.Click Create API key and copy the generated string.

5.aste this string into your .env file as the GEMINI_API_KEY.

B. How to set up the Email OTP (Gmail App Password):
You cannot use your standard Gmail password to send emails via PHPMailer. You must generate a dedicated App Password.

1.Go to your Google Account Manage Settings.

2.Navigate to Security on the left menu.

3.Ensure 2-Step Verification is turned ON.

4.Search for App Passwords in the search bar (or find it under 2-Step Verification settings).

5.Create a new App Password (name it "WorkConnect Local").

6.Google will generate a 16-letter password (e.g., abcd efgh ijkl mnop).

7.Paste this 16-letter password (with no spaces) into your .env file as the MAIL_PASSWORD.

6. Run the Application

1.Start Apache and MySQL from your XAMPP control panel.

2.Open your web browser and navigate to: http://localhost/WorkConnect (or your appropriate local URL).

3.You should now see the login screen!

🛡️ Security Features
-Mandatory Business Verification: Employers must submit DTI/SEC permits, which are manually reviewed by an Admin before they can post jobs.

-Anti-Hoarding Logic: Jobseekers are limited to a maximum number of pending applications to prevent spam.

-Prepared Statements: All SQL queries are secured against SQL Injection.

-Encrypted Passwords: Passwords are mathematically hashed using BCRYPT before entering the database.