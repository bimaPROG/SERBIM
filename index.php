
<?php
require_once "koneksi.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111318">

    <title>SERBIM — Your Device, Our Expertise.</title>
    <meta name="description" content="SERBIM adalah layanan servis laptop, PC, dan smartphone dengan penanganan profesional.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
<script>
    try {
        if (sessionStorage.getItem("serbimIntroSeen") === "1") {
            document.documentElement.classList.add("serbim-intro-seen");
        } else {
            document.documentElement.classList.add("serbim-intro-pending");
        }
    } catch (error) {
        document.documentElement.classList.add("serbim-intro-pending");
    }
</script>
</head>

<body>

    <!-- FUTURISTIC INTRO -->
    <div id="serbim-intro" aria-label="SERBIM introduction">

        <div class="intro-grid"></div>
        <div class="intro-scanline"></div>
        <div class="intro-noise"></div>

        <div class="intro-top">
            <span>SERBIM <i>//</i> DIGITAL SYSTEM</span>
            <span>SYS.001 — 2026</span>
        </div>

        <div class="intro-center">

            <div class="intro-orbit intro-orbit-one">
                <span></span>
            </div>

            <div class="intro-orbit intro-orbit-two">
                <span></span>
            </div>

            <div class="intro-orbit intro-orbit-three"></div>

            <div class="intro-core">
                <span>S.</span>
            </div>

            <div class="intro-brand">
                <h1>SERBIM<span>.</span></h1>
                <p>YOUR DEVICE, OUR EXPERTISE.</p>
            </div>

            <div class="intro-loading">
                <div class="intro-loading-info">
                    <span id="intro-status">INITIALIZING SYSTEM...</span>
                    <span id="intro-percent">00%</span>
                </div>

                <div class="intro-progress">
                    <div id="intro-progress-bar"></div>
                </div>
            </div>

            <div class="intro-system-info">
                <span>3D ENGINE <b>READY</b></span>
                <span>INTERFACE <b>LOADING</b></span>
                <span>HARDWARE <b>ONLINE</b></span>
            </div>

        </div>

        <div class="intro-bottom">
            <span>ADVANCED DEVICE CARE EXPERIENCE</span>
            <button type="button" id="intro-skip">SKIP INTRO ↗</button>
        </div>

    </div>
    <!-- END INTRO -->


    <!-- NAVIGATION -->
    <header class="navbar">

        <a href="index.php" class="logo">
            <span class="logo-symbol">S.</span>
            <span class="logo-name">SERBIM</span>
        </a>

        <div class="nav-right">
            <span class="nav-label">REPAIR SERVICE SYSTEM</span>

            <button class="menu-toggle" id="menuToggle" aria-label="Buka menu" aria-expanded="false">
                <span id="menuText">MENU</span>
                <span class="menu-icon">
                    <span></span>
                    <span></span>
                </span>
            </button>
        </div>

    </header>


    <!-- FULLSCREEN MENU -->
    <div class="fullscreen-menu" id="fullscreenMenu" aria-hidden="true">

        <nav class="menu-links">
            <a href="#home"><span>01.</span> HOME</a>
            <a href="#services"><span>02.</span> SERVICES</a>
            <a href="#about"><span>03.</span> ABOUT</a>
            <a href="#process"><span>04.</span> PROCESS</a>
            <a href="#contact"><span>05.</span> CONTACT</a>
            <a href="auth/login.php"><span>06.</span> LOGIN</a>
        </nav>

        <div class="menu-footer">
            <span>SERBIM © 2026</span>
            <span>YOUR DEVICE, OUR EXPERTISE.</span>
        </div>

    </div>


    <!-- HERO -->
    <main id="home">

        <section class="hero container">

            <div class="hero-3d-container">
                <div id="serbim-3d"></div>

                <div class="hero-3d-label">
                    <span>01 / HARDWARE</span>
                    <span>SERBIM 3D EXPERIENCE</span>
                </div>
            </div>

            <div class="hero-content">

                <div class="hero-label">
                    <span class="status-dot"></span>
                    DEVICE REPAIR & MANAGEMENT
                </div>

                <h1>
                    YOUR DEVICE.
                    <br>
                    OUR <span>EXPERTISE.</span>
                </h1>

                <p class="hero-description">
                    Solusi profesional untuk perbaikan laptop,
                    komputer, dan smartphone. Kami membantu
                    perangkatmu kembali bekerja optimal.
                </p>

                <div class="hero-actions">
                    <a href="#services" class="btn-primary">
                        EXPLORE SERVICES <span>↗</span>
                    </a>

                    <a href="auth/login.php" class="btn-secondary">
                        LOGIN ACCOUNT
                    </a>
                </div>

            </div>

            <div class="hero-visual">
                <div class="visual-label">01 / SERBIM DEVICE CARE</div>

                <div class="hero-image">
                    <img
                        src="https://images.unsplash.com/photo-1496181133206-80ce9b88a853?auto=format&fit=crop&w=1200&q=85"
                        alt="Laptop premium untuk layanan perbaikan SERBIM"
                    >
                </div>

                <div class="visual-caption">
                    <span>PRECISION. QUALITY. TRUST.</span>
                    <span>EST. 2026</span>
                </div>

                <div class="lime-decoration"></div>
            </div>

            <div class="hero-index">
                <span>SCROLL TO EXPLORE</span>
                <span>↓</span>
            </div>

        </section>


        <!-- MARQUEE -->
        <section class="marquee">
            <div class="marquee-track">
                <span>DEVICE CARE</span><span>✳</span>
                <span>PROFESSIONAL REPAIR</span><span>✳</span>
                <span>SMART SOLUTIONS</span><span>✳</span>
                <span>DEVICE CARE</span><span>✳</span>
                <span>PROFESSIONAL REPAIR</span><span>✳</span>
                <span>SMART SOLUTIONS</span><span>✳</span>
            </div>
        </section>


        <!-- SERVICES -->
        <section class="services-section container" id="services">

            <div class="section-heading">
                <div>
                    <span class="eyebrow">01 / WHAT WE DO</span>
                    <h2>OUR <span>SERVICES.</span></h2>
                </div>

                <p>
                    Penanganan perangkat dengan pendekatan
                    profesional dan solusi yang tepat.
                </p>
            </div>

            <div class="services-grid">

                <article class="service-card">
                    <div class="service-number">01 / LAPTOP</div>

                    <div class="service-image">
                        <img
                            src="https://images.unsplash.com/photo-1588872657578-7efd1f1555ed?auto=format&fit=crop&w=900&q=80"
                            alt="Laptop"
                            loading="lazy"
                        >
                    </div>

                    <h3>LAPTOP REPAIR</h3>
                    <p>Perawatan hardware, software, dan troubleshooting laptop.</p>
                    <span class="service-arrow">↗</span>
                </article>

                <article class="service-card">
                    <div class="service-number">02 / COMPUTER</div>

                    <div class="service-image">
                        <img
                            src="https://images.unsplash.com/photo-1587202372775-e229f172b9d7?auto=format&fit=crop&w=900&q=80"
                            alt="Komputer desktop"
                            loading="lazy"
                        >
                    </div>

                    <h3>PC REPAIR</h3>
                    <p>Perakitan, upgrade komponen, dan perbaikan komputer.</p>
                    <span class="service-arrow">↗</span>
                </article>

                <article class="service-card">
                    <div class="service-number">03 / SMARTPHONE</div>

                    <div class="service-image">
                        <img
                            src="https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=900&q=80"
                            alt="Smartphone"
                            loading="lazy"
                        >
                    </div>

                    <h3>PHONE REPAIR</h3>
                    <p>Pemeriksaan dan penanganan masalah smartphone.</p>
                    <span class="service-arrow">↗</span>
                </article>

            </div>
        </section>


        <!-- ABOUT -->
        <section class="about-section" id="about">

            <div class="container about-content">

                <div class="about-image">
                    <img
                        src="https://images.unsplash.com/photo-1581092918056-0c4c3acd3789?auto=format&fit=crop&w=1200&q=85"
                        alt="Teknisi sedang melakukan pekerjaan teknis"
                        loading="lazy"
                    >
                    <span>ENGINEERED WITH PRECISION.</span>
                </div>

                <div class="about-text">
                    <span class="eyebrow">02 / ABOUT SERBIM</span>

                    <h2>MORE THAN<br>JUST A <span>REPAIR.</span></h2>

                    <p>
                        SERBIM merupakan sistem layanan servis perangkat
                        yang dirancang untuk membuat proses perbaikan
                        lebih terorganisir, transparan, dan mudah dipantau.
                    </p>

                    <p>
                        Dari booking hingga perangkat selesai diperbaiki,
                        setiap proses dirancang agar pelanggan mendapatkan
                        pengalaman servis yang lebih baik.
                    </p>

                    <a href="#process" class="text-link">
                        DISCOVER OUR PROCESS ↗
                    </a>
                </div>

            </div>
        </section>


        <!-- PROCESS -->
        <section class="process-section container" id="process">

            <div class="section-heading">
                <div>
                    <span class="eyebrow">03 / HOW IT WORKS</span>
                    <h2>THE REPAIR <span>PROCESS.</span></h2>
                </div>

                <p>Proses servis yang jelas dari awal hingga selesai.</p>
            </div>

            <div class="process-grid">

                <article class="process-card">
                    <span>01</span>
                    <h3>BOOKING</h3>
                    <p>Pelanggan mengisi formulir booking perangkat.</p>
                </article>

                <article class="process-card">
                    <span>02</span>
                    <h3>INSPECTION</h3>
                    <p>Teknisi melakukan pemeriksaan kondisi perangkat.</p>
                </article>

                <article class="process-card">
                    <span>03</span>
                    <h3>APPROVAL</h3>
                    <p>Pelanggan menyetujui estimasi biaya perbaikan.</p>
                </article>

                <article class="process-card">
                    <span>04</span>
                    <h3>REPAIR</h3>
                    <p>Teknisi melakukan perbaikan dan pelanggan dapat memantau progres.</p>
                </article>

            </div>
        </section>


        <!-- CONTACT -->
        <section class="contact-section" id="contact">

            <div class="container contact-content">

                <span class="eyebrow">04 / GET STARTED</span>

                <h2>LET'S FIX<br><span>YOUR DEVICE.</span></h2>

                <p>
                    Mulai proses servis perangkatmu bersama SERBIM.
                </p>

                <a href="auth/login.php" class="btn-primary">
                    GET STARTED <span>↗</span>
                </a>

                <div class="contact-location">
                    SERVICE PROJECT LOCATION — SMK INFORMATIKA CBI
                </div>

            </div>
        </section>

    </main>


    <!-- FOOTER -->
    <footer class="footer">
        <div class="container footer-content">

            <a href="index.php" class="logo">
                <span class="logo-symbol">S.</span>
                <span class="logo-name">SERBIM</span>
            </a>

            <p>YOUR DEVICE, OUR EXPERTISE.</p>

            <span>© 2026 SERBIM. ALL RIGHTS RESERVED.</span>

        </div>
    </footer>


    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="assets/js/script.js"></script>

</body>
</html>
