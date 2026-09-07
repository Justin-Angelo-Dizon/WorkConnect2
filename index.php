<?php
// index.php
session_start();

// Keep existing login redirects exactly as they are
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'employer') {
        header("Location: employer/employer_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'jobseeker') {
        header("Location: jobseeker/jobseeker_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'admin') {
        header("Location: admin/admin_dashboard.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>WorkConnect | Valenzuela City</title>

    <!-- Consistent Google Font Import -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">

    <style>
        /* =========================================================
            WORKCONNECT LANDING PAGE - CONSISTENT DESIGN SYSTEM
        ========================================================= */

        :root {
            /* Brand / Colors */
            --jobseeker-primary: #00BFA6;
            --jobseeker-hover: #00A38D;
            --jobseeker-primary-soft: #E6FBF8;
            --jobseeker-navy: #0D1B2A;
            --jobseeker-navy-light: #16283D;
            --jobseeker-navy-soft: #1F3348;
            
            /* Surfaces & UI */
            --bg-light: #F6F8F9;
            --surface: #FFFFFF;
            --surface-muted: #F4F6F8;
            --surface-muted-2: #EDF0F2;

            /* Text */
            --text-main: #0D1B2A;
            --text-heading: #16283D;
            --text-muted: #5C6B7A;
            --text-faint: #8895A3;
            --white: #FFFFFF;

            /* Border / Shadows */
            --border-color: #E4E8EB;
            --border-color-strong: #D6DCE1;
            --shadow-sm: 0 2px 10px rgba(13, 27, 42, 0.06);
            --shadow-md: 0 10px 28px rgba(13, 27, 42, 0.10);
            --shadow-glow-teal: 0 8px 22px rgba(0, 191, 166, 0.28);

            /* Mapping legacy variables for safety */
            --navy: var(--jobseeker-navy);
            --teal: var(--jobseeker-primary);
            --gray: var(--border-color);
            --muted: var(--text-muted);
            --background: var(--bg-light);
        }

        .wc-page,
        .wc-page * {
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        }

        html {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .wc-page {
            min-height: 100vh;
            width: 100%;
            margin: 0;
            padding: 0;

            background: var(--background);
            color: var(--text-main);

            display: flex;
            flex-direction: column;
        }

        .wc-page a {
            text-decoration: none;
        }

        /* =========================================================
            HEADER
        ========================================================= */

        .wc-header {
            width: 100%;
            height: 76px;

            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 0 7%;

            background: var(--surface);
            border-bottom: 1px solid var(--border-color);
        }

        .wc-logo {
            display: flex;
            align-items: center;
            gap: 11px;

            color: var(--text-heading);
        }

        .wc-logo-mark {
            width: 38px;
            height: 38px;

            display: flex;
            align-items: center;
            justify-content: center;

            border-radius: 10px;

            background: var(--teal);
            color: var(--white);

            font-size: 19px;
            font-weight: 800;
        }

        .wc-logo-text {
            font-size: 20px;
            font-weight: 750;
            letter-spacing: -0.4px;
            color: var(--text-heading);
        }

        .wc-header-location {
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 500;
        }

        /* =========================================================
            MAIN
        ========================================================= */

        .wc-main {
            flex: 1;

            width: 100%;
            max-width: 1240px;

            margin: 0 auto;
            padding: 70px 32px 65px;

            display: grid;
            grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
            align-items: center;
            gap: 80px;
        }

        /* =========================================================
            LEFT SIDE
        ========================================================= */

        .wc-intro {
            max-width: 500px;
        }

        .wc-eyebrow {
            display: flex;
            align-items: center;
            gap: 9px;

            margin-bottom: 20px;

            color: var(--jobseeker-hover);

            font-size: 12px;
            font-weight: 750;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .wc-eyebrow::before {
            content: "";

            width: 26px;
            height: 2px;

            background: var(--teal);
        }

        .wc-intro-title {
            margin: 0 0 22px;

            color: var(--text-heading);

            font-size: clamp(46px, 5vw, 68px);
            line-height: 1.02;
            letter-spacing: -3px;
            font-weight: 800;
        }

        .wc-intro-title span {
            color: var(--teal);
        }

        .wc-intro-description {
            max-width: 470px;

            margin: 0 0 28px;

            color: var(--text-muted);

            font-size: 16px;
            line-height: 1.7;
        }

        .wc-intro-note {
            display: flex;
            align-items: center;
            gap: 10px;

            color: var(--text-heading);

            font-size: 13px;
            font-weight: 600;
        }

        .wc-check {
            width: 28px;
            height: 28px;

            display: flex;
            align-items: center;
            justify-content: center;

            border-radius: 50%;

            background: var(--jobseeker-primary-soft);
            color: var(--jobseeker-hover);

            flex-shrink: 0;
        }

        .wc-check svg {
            width: 14px;
            height: 14px;
        }

        /* =========================================================
            RIGHT SIDE
        ========================================================= */

        .wc-role-area {
            width: 100%;
            max-width: 650px;
            margin-left: auto;
        }

        .wc-role-heading {
            margin-bottom: 20px;
        }

        .wc-role-heading h2 {
            margin: 0 0 5px;

            color: var(--text-heading);

            font-size: 21px;
            font-weight: 750;
            letter-spacing: -0.3px;
        }

        .wc-role-heading p {
            margin: 0;

            color: var(--text-muted);

            font-size: 14px;
        }

        /* =========================================================
            CARDS
        ========================================================= */

        .wc-role-cards {
            width: 100%;

            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .wc-role-card {
            min-width: 0;
            min-height: 330px;

            padding: 28px;

            display: flex;
            flex-direction: column;

            background: var(--surface);

            border: 1px solid var(--border-color);
            border-radius: 14px;

            color: var(--text-main);

            box-shadow: var(--shadow-sm);

            transition:
                transform 0.2s ease,
                border-color 0.2s ease,
                box-shadow 0.2s ease;
        }

        .wc-role-card:hover {
            transform: translateY(-4px);

            border-color: rgba(0, 191, 166, 0.5);

            box-shadow: var(--shadow-md);
        }

        /* =========================================================
            ICON
        ========================================================= */

        .wc-card-icon {
            width: 52px;
            height: 52px;

            display: flex;
            align-items: center;
            justify-content: center;

            margin-bottom: 25px;

            border-radius: 13px;

            background: var(--jobseeker-primary-soft);
            color: var(--jobseeker-hover);
        }

        .wc-card-icon svg {
            width: 25px;
            height: 25px;
            stroke-width: 1.8;
        }

        /* =========================================================
            CARD CONTENT
        ========================================================= */

        .wc-role-card h3 {
            margin: 0 0 11px;

            color: var(--text-heading);

            font-size: 21px;
            line-height: 1.25;
            font-weight: 750;
            letter-spacing: -0.3px;
        }

        .wc-role-card p {
            margin: 0 0 25px;

            color: var(--text-muted);

            font-size: 14px;
            line-height: 1.65;
        }

        /* =========================================================
            CARD BUTTON
        ========================================================= */

        .wc-role-button {
            width: 100%;
            min-height: 46px;

            margin-top: auto;

            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;

            border: 1px solid var(--teal);
            border-radius: 10px;

            background: var(--teal);
            color: var(--white);

            font-size: 14px;
            font-weight: 750;

            transition:
                background 0.2s ease,
                color 0.2s ease,
                border-color 0.2s ease,
                box-shadow 0.2s ease;
        }

        .wc-role-button svg {
            width: 16px;
            height: 16px;
            transition: transform 0.2s ease;
        }

        .wc-role-card:hover .wc-role-button {
            background: var(--jobseeker-navy);
            border-color: var(--jobseeker-navy);
            color: var(--white);
            box-shadow: var(--shadow-glow-teal);
        }

        .wc-role-card:hover .wc-role-button svg {
            transform: translateX(3px);
        }

        /* =========================================================
            FOOTER
        ========================================================= */

        .wc-footer {
            width: 100%;
            max-width: 1240px;

            margin: 0 auto;
            padding: 20px 32px 26px;

            display: flex;
            align-items: center;
            justify-content: space-between;

            border-top: 1px solid var(--border-color);
        }

        .wc-footer-copy,
        .wc-admin-link {
            color: var(--text-muted);

            font-size: 12px;
            font-weight: 500;
        }

        .wc-admin-link {
            font-weight: 650;
            transition: color 0.2s ease;
        }

        .wc-admin-link:hover {
            color: var(--jobseeker-hover);
        }

        /* =========================================================
            TABLET
        ========================================================= */

        @media (max-width: 900px) {
            .wc-header {
                padding: 0 5%;
            }

            .wc-main {
                grid-template-columns: 1fr;
                gap: 50px;
                padding-top: 55px;
                padding-bottom: 50px;
            }

            .wc-intro {
                max-width: 650px;
            }

            .wc-intro-title {
                font-size: 54px;
            }

            .wc-role-area {
                max-width: 700px;
                margin: 0;
            }
        }

        /* =========================================================
            MOBILE
        ========================================================= */

        @media (max-width: 600px) {
            .wc-header {
                height: 68px;
                padding: 0 20px;
            }

            .wc-logo-mark {
                width: 35px;
                height: 35px;
            }

            .wc-logo-text {
                font-size: 18px;
            }

            .wc-header-location {
                display: none;
            }

            .wc-main {
                display: block;
                padding: 42px 20px 35px;
            }

            .wc-intro {
                margin-bottom: 42px;
            }

            .wc-eyebrow {
                font-size: 10px;
            }

            .wc-intro-title {
                font-size: 43px;
                letter-spacing: -2px;
            }

            .wc-intro-description {
                font-size: 15px;
            }

            .wc-role-heading h2 {
                font-size: 19px;
            }

            .wc-role-cards {
                grid-template-columns: 1fr;
            }

            .wc-role-card {
                min-height: 290px;
                padding: 24px;
            }

            .wc-footer {
                padding: 18px 20px 22px;
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
        }

        /* =========================================================
            VERY SMALL DEVICES
        ========================================================= */

        @media (max-width: 380px) {
            .wc-intro-title {
                font-size: 37px;
            }

            .wc-role-card {
                padding: 21px;
            }
        }
    </style>
</head>

<body>

<div class="wc-page">

    <!-- HEADER -->
    <header class="wc-header">

        <a href="index.php" class="wc-logo">

            <div class="wc-logo-mark">
                W
            </div>

            <span class="wc-logo-text">
                WorkConnect
            </span>

        </a>

        <div class="wc-header-location">
            Valenzuela City
        </div>

    </header>


    <!-- MAIN -->
    <main class="wc-main">

        <!-- LEFT -->
        <section class="wc-intro">

            <div class="wc-eyebrow">
                Local opportunities. Real careers.
            </div>

            <h1 class="wc-intro-title">
                Connect with the
                <span>right opportunity.</span>
            </h1>

            <p class="wc-intro-description">
                WorkConnect connects jobseekers with local opportunities
                and helps employers discover talent in Valenzuela City.
            </p>

            <div class="wc-intro-note">

                <span class="wc-check">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="m5 12 4 4L19 6"/>
                    </svg>

                </span>

                Built for the local workforce and businesses.

            </div>

        </section>


        <!-- RIGHT -->
        <section class="wc-role-area">

            <div class="wc-role-heading">

                <h2>
                    How would you like to continue?
                </h2>

                <p>
                    Select your account type to get started.
                </p>

            </div>


            <div class="wc-role-cards">

                <!-- JOBSEEKER -->

                <a
                    href="jobseeker/jobseeker_login.php"
                    class="wc-role-card"
                >

                    <div class="wc-card-icon">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21c0-4.2 3.6-7 8-7s8 2.8 8 7"/>
                        </svg>

                    </div>

                    <h3>
                        I'm a Jobseeker
                    </h3>

                    <p>
                        Discover job opportunities, build your professional
                        profile, and find work that matches your skills.
                    </p>

                    <div class="wc-role-button">

                        Find Jobs

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M5 12h14"/>
                            <path d="m13 6 6 6-6 6"/>
                        </svg>

                    </div>

                </a>


                <!-- EMPLOYER -->

                <a
                    href="employer/employer_login.php"
                    class="wc-role-card"
                >

                    <div class="wc-card-icon">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M3 21h18"/>
                            <path d="M5 21V7l7-4 7 4v14"/>
                            <path d="M9 21v-4h6v4"/>
                            <path d="M9 10h1"/>
                            <path d="M14 10h1"/>
                            <path d="M9 13h1"/>
                            <path d="M14 13h1"/>
                        </svg>

                    </div>

                    <h3>
                        I'm an Employer
                    </h3>

                    <p>
                        Post job openings, manage applicants, and connect
                        with qualified local talent for your organization.
                    </p>

                    <div class="wc-role-button">

                        Hire Talent

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M5 12h14"/>
                            <path d="m13 6 6 6-6 6"/>
                        </svg>

                    </div>

                </a>

            </div>

        </section>

    </main>


    <!-- FOOTER -->
    <footer class="wc-footer">

        <span class="wc-footer-copy">
            &copy; <?= date('Y') ?> WorkConnect Valenzuela
        </span>

        <a
            href="admin/admin_login.php"
            class="wc-admin-link"
        >
            Admin Portal
        </a>

    </footer>

</div>

</body>
</html>