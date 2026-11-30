
/* =========================================
   SERBIM — COMPLETE INTERACTIVE EXPERIENCE
   Navigation • Scroll Reveal • Three.js • Intro
========================================= */


/* =========================================
   1. NAVIGATION MENU — LIQUID GLASS
========================================= */

document.addEventListener("DOMContentLoaded", () => {

    const menuButton = document.querySelector(".menu-toggle");
    const fullscreenMenu = document.querySelector(".fullscreen-menu");

    if (menuButton && fullscreenMenu) {

        let menuOpened = false;
        let closeTimer = null;

        const CLOSE_DURATION = 650;

        menuButton.setAttribute("aria-expanded", "false");
        fullscreenMenu.setAttribute("aria-hidden", "true");

        function openMenu() {

            clearTimeout(closeTimer);

            menuOpened = true;

            fullscreenMenu.style.display = "flex";

            // Paksa browser membaca kondisi awal
            fullscreenMenu.classList.remove("active");
            fullscreenMenu.classList.remove("closing");

            void fullscreenMenu.offsetWidth;

            requestAnimationFrame(() => {

                fullscreenMenu.classList.add("active");

                menuButton.classList.add("active");

                menuButton.setAttribute("aria-expanded", "true");
                fullscreenMenu.setAttribute("aria-hidden", "false");

                document.body.classList.add("menu-open");

            });
        }

        function closeMenu() {

            if (!menuOpened) return;

            menuOpened = false;

            clearTimeout(closeTimer);

            // Mulai animasi keluar
            fullscreenMenu.classList.remove("active");

            // Paksa browser memproses perubahan class
            void fullscreenMenu.offsetWidth;

            fullscreenMenu.classList.add("closing");

            menuButton.classList.remove("active");

            menuButton.setAttribute("aria-expanded", "false");
            fullscreenMenu.setAttribute("aria-hidden", "true");

            document.body.classList.remove("menu-open");

            // Sembunyikan setelah transisi selesai
            closeTimer = setTimeout(() => {

                if (!menuOpened) {

                    fullscreenMenu.classList.remove("closing");
                    fullscreenMenu.style.display = "none";

                }

            }, CLOSE_DURATION);

        }

        // Tombol buka/tutup
        menuButton.addEventListener("click", () => {

            if (menuOpened) {
                closeMenu();
            } else {
                openMenu();
            }

        });

        // Klik link navigasi
        fullscreenMenu.querySelectorAll("a").forEach(link => {

            link.addEventListener("click", () => {

                closeMenu();

            });

        });

        // Tutup menggunakan Escape
        document.addEventListener("keydown", event => {

            if (event.key === "Escape" && menuOpened) {

                closeMenu();
                menuButton.focus();

            }

        });

        // Tutup saat klik background
        fullscreenMenu.addEventListener("click", event => {

            if (event.target === fullscreenMenu) {
                closeMenu();
            }

        });

    }


    /* =====================================
       2. NAVBAR SCROLL EFFECT
    ===================================== */

    const navbar = document.querySelector(".navbar");

    function updateNavbar() {

        if (!navbar) return;

        navbar.classList.toggle(
            "scrolled",
            window.scrollY > 40
        );

    }

    updateNavbar();

    window.addEventListener("scroll", updateNavbar, {
        passive: true
    });


    /* =====================================
       3. SCROLL REVEAL ANIMATION
    ===================================== */

    const revealElements = document.querySelectorAll(
        ".section-heading, .service-card, .about-image, " +
        ".about-text, .process-card, .contact-content, .footer-content"
    );

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    if (!reducedMotion && "IntersectionObserver" in window) {

        revealElements.forEach((element, index) => {

            element.style.opacity = "0";
            element.style.transform = "translateY(35px)";

            element.style.transition =
                "opacity .8s ease, " +
                "transform .8s cubic-bezier(.2,.7,.2,1)";

            element.style.transitionDelay =
                `${(index % 4) * 100}ms`;

        });

        const revealObserver = new IntersectionObserver(
            entries => {

                entries.forEach(entry => {

                    if (entry.isIntersecting) {

                        entry.target.style.opacity = "1";
                        entry.target.style.transform = "translateY(0)";

                        revealObserver.unobserve(entry.target);

                    }

                });

            },
            {
                threshold: 0.12
            }
        );

        revealElements.forEach(element => {
            revealObserver.observe(element);
        });

    }


    /* =====================================
       4. THREE.JS LAPTOP EXPERIENCE
    ===================================== */

    const container = document.getElementById("serbim-3d");

    if (!container || typeof THREE === "undefined") {

        console.warn(
            "SERBIM: Three.js atau container 3D tidak ditemukan."
        );

        return;

    }

    const scene = new THREE.Scene();

    const camera = new THREE.PerspectiveCamera(
        36,
        1,
        0.1,
        100
    );

    camera.position.set(0, 2.2, 8.5);
    camera.lookAt(0, 0.8, 0);

    const renderer = new THREE.WebGLRenderer({
        alpha: true,
        antialias: true
    });

    renderer.setPixelRatio(
        Math.min(window.devicePixelRatio, 2)
    );

    renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.15;

    container.appendChild(renderer.domElement);


    /* =====================================
       5. MATERIALS
    ===================================== */

    const metal = new THREE.MeshStandardMaterial({
        color: 0x343943,
        metalness: 0.92,
        roughness: 0.24
    });

    const darkMetal = new THREE.MeshStandardMaterial({
        color: 0x171a20,
        metalness: 0.8,
        roughness: 0.32
    });

    const black = new THREE.MeshStandardMaterial({
        color: 0x08090c,
        metalness: 0.25,
        roughness: 0.4
    });

    const lime = new THREE.MeshStandardMaterial({
        color: 0xe5ff45,
        emissive: 0x647b12,
        emissiveIntensity: 0.35,
        metalness: 0.45,
        roughness: 0.25
    });

    const keyboardMaterial = new THREE.MeshStandardMaterial({
        color: 0x20232a,
        metalness: 0.35,
        roughness: 0.5
    });


    /* =====================================
       6. LAPTOP BODY
    ===================================== */

    const laptop = new THREE.Group();
    scene.add(laptop);

    function addBox(parent, width, height, depth, material, x, y, z) {

        const mesh = new THREE.Mesh(
            new THREE.BoxGeometry(width, height, depth),
            material
        );

        mesh.position.set(x, y, z);
        parent.add(mesh);

        return mesh;

    }

    addBox(laptop, 4.2, 0.16, 2.8, metal, 0, 0, 0);
    addBox(laptop, 3.95, 0.045, 2.55, darkMetal, 0, -0.09, 0);
    addBox(laptop, 4.05, 0.025, 2.65, darkMetal, 0, 0.09, 0);


    /* =====================================
       7. KEYBOARD
    ===================================== */

    const keyboard = new THREE.Group();

    keyboard.position.set(0, 0.115, -0.48);
    laptop.add(keyboard);

    for (let row = 0; row < 5; row++) {

        for (let col = 0; col < 14; col++) {

            addBox(
                keyboard,
                0.22, 0.045, 0.22,
                keyboardMaterial,
                -1.65 + col * 0.255,
                0,
                row * 0.29
            );

        }

    }

    addBox(keyboard, 1.05, 0.045, 0.17, black, 0, 0.025, 1.52);


    /* =====================================
       8. TRACKPAD & PORTS
    ===================================== */

    addBox(laptop, 1.01, 0.012, 0.71, metal, 0, 0.11, 0.91);
    addBox(laptop, 0.95, 0.018, 0.65, black, 0, 0.12, 0.91);

    for (let i = 0; i < 3; i++) {

        addBox(
            laptop,
            0.16, 0.045, 0.025,
            black,
            -1.35 + i * 0.4,
            -0.015,
            1.405
        );

    }


    /* =====================================
       9. SCREEN
    ===================================== */

    const screenGroup = new THREE.Group();

    screenGroup.position.set(0, 0.08, -1.28);
    laptop.add(screenGroup);

    addBox(screenGroup, 4.15, 2.65, 0.14, metal, 0, 1.32, 0);
    addBox(screenGroup, 3.98, 2.48, 0.025, black, 0, 1.32, 0.079);


    /* =====================================
       10. SERBIM SCREEN INTERFACE
    ===================================== */

    const screenCanvas = document.createElement("canvas");

    screenCanvas.width = 1024;
    screenCanvas.height = 640;

    const ctx = screenCanvas.getContext("2d");

    ctx.fillStyle = "#111318";
    ctx.fillRect(0, 0, 1024, 640);

    ctx.fillStyle = "#E5FF45";
    ctx.fillRect(0, 0, 1024, 12);

    ctx.fillStyle = "#F2F0EA";
    ctx.font = "bold 62px Arial";
    ctx.fillText("SERBIM.", 70, 125);

    ctx.fillStyle = "#85868C";
    ctx.font = "24px Arial";
    ctx.fillText("YOUR DEVICE, OUR EXPERTISE.", 72, 170);

    ctx.strokeStyle = "#3a3d42";
    ctx.lineWidth = 2;

    ctx.beginPath();
    ctx.moveTo(70, 220);
    ctx.lineTo(950, 220);
    ctx.stroke();

    ctx.fillStyle = "#E5FF45";
    ctx.font = "bold 34px Arial";
    ctx.fillText("DEVICE CARE SYSTEM", 70, 295);

    ctx.fillStyle = "#F2F0EA";
    ctx.font = "25px Arial";
    ctx.fillText("Professional repair experience.", 70, 355);

    const deviceNames = [
        "LAPTOP",
        "COMPUTER",
        "SMARTPHONE"
    ];

    for (let i = 0; i < 3; i++) {

        const x = 70 + i * 300;

        ctx.fillStyle = "#20232a";
        ctx.fillRect(x, 420, 260, 125);

        ctx.fillStyle = "#E5FF45";
        ctx.fillRect(x, 420, 260, 7);

        ctx.fillStyle = "#F2F0EA";
        ctx.font = "bold 23px Arial";
        ctx.fillText(deviceNames[i], x + 20, 475);

        ctx.fillStyle = "#85868C";
        ctx.font = "18px Arial";
        ctx.fillText("SERVICE / 0" + (i + 1), x + 20, 510);

    }

    const screenTexture = new THREE.CanvasTexture(screenCanvas);

    screenTexture.encoding = THREE.sRGBEncoding;

    const screenDisplay = new THREE.Mesh(
        new THREE.PlaneGeometry(3.82, 2.36),
        new THREE.MeshBasicMaterial({
            map: screenTexture
        })
    );

    screenDisplay.position.set(0, 1.32, 0.095);
    screenGroup.add(screenDisplay);

    const cameraDot = new THREE.Mesh(
        new THREE.SphereGeometry(0.035, 16, 16),
        lime
    );

    cameraDot.position.set(0, 2.56, 0.105);
    screenGroup.add(cameraDot);

    const logo = new THREE.Mesh(
        new THREE.CircleGeometry(0.10, 32),
        lime
    );

    logo.position.set(0, 1.32, 0.11);
    screenGroup.add(logo);

    screenGroup.rotation.x = -0.12;


    /* =====================================
       11. STUDIO LIGHTING
    ===================================== */

    scene.add(new THREE.AmbientLight(0xffffff, 1.1));

    const keyLight = new THREE.DirectionalLight(0xffffff, 3);

    keyLight.position.set(4, 6, 5);
    scene.add(keyLight);

    const limeLight = new THREE.PointLight(0xe5ff45, 22, 12);

    limeLight.position.set(-3, 2, -2);
    scene.add(limeLight);

    const blueLight = new THREE.PointLight(0x7088ff, 12, 10);

    blueLight.position.set(3, 2, 3);
    scene.add(blueLight);


    /* =====================================
       12. FLOATING RING
    ===================================== */

    const ring = new THREE.Mesh(
        new THREE.TorusGeometry(2.8, 0.012, 8, 120),
        lime
    );

    ring.rotation.x = Math.PI / 2.4;
    ring.rotation.y = 0.3;
    ring.position.y = 0.2;

    scene.add(ring);


    /* =====================================
       13. LAPTOP ROTATION CONTROL
    ===================================== */

    let rotationX = -0.12;
    let rotationY = -0.35;

    let velocityX = 0;
    let velocityY = 0;

    let dragging = false;

    let previousX = 0;
    let previousY = 0;

    container.style.touchAction = "pan-y";

    container.addEventListener("pointerdown", event => {

        dragging = true;

        previousX = event.clientX;
        previousY = event.clientY;

        container.setPointerCapture(event.pointerId);

    });

    container.addEventListener("pointermove", event => {

        if (!dragging) return;

        const deltaX = event.clientX - previousX;
        const deltaY = event.clientY - previousY;

        rotationY += deltaX * 0.012;
        rotationX += deltaY * 0.008;

        rotationX = Math.max(-0.8, Math.min(0.45, rotationX));

        velocityY = deltaX * 0.002;
        velocityX = deltaY * 0.001;

        previousX = event.clientX;
        previousY = event.clientY;

    });

    function stopDragging() {
        dragging = false;
    }

    container.addEventListener("pointerup", stopDragging);
    container.addEventListener("pointercancel", stopDragging);
    container.addEventListener("lostpointercapture", stopDragging);


    /* =====================================
       14. RESPONSIVE RENDERING
    ===================================== */

    function resizeScene() {

        const width = container.clientWidth;
        const height = container.clientHeight;

        if (!width || !height) return;

        camera.aspect = width / height;
        camera.updateProjectionMatrix();

        renderer.setSize(width, height);

    }

    const resizeObserver = new ResizeObserver(resizeScene);

    resizeObserver.observe(container);


    /* =====================================
       15. THREE.JS ANIMATION LOOP
    ===================================== */

    const clock = new THREE.Clock();

    function animate() {

        requestAnimationFrame(animate);

        const elapsed = clock.getElapsedTime();

        if (!dragging) {

            rotationY += velocityY;
            rotationX += velocityX;

            velocityY *= 0.94;
            velocityX *= 0.94;

        }

        laptop.rotation.y +=
            (rotationY - laptop.rotation.y) * 0.12;

        laptop.rotation.x +=
            (rotationX - laptop.rotation.x) * 0.12;

        laptop.position.y = Math.sin(elapsed * 1.2) * 0.07;

        ring.rotation.z = elapsed * 0.12;

        renderer.render(scene, camera);

    }

    resizeScene();
    animate();

});


/* =========================================
   16. SERBIM — FUTURISTIC INTRO CONTROLLER
========================================= */

(() => {

    const intro = document.getElementById("serbim-intro");
    const root = document.documentElement;

    if (!intro) {

        root.classList.remove("serbim-intro-pending");
        return;

    }

    const skipButton = document.getElementById("intro-skip");
    const progressBar = document.getElementById("intro-progress-bar");
    const percentText = document.getElementById("intro-percent");
    const statusText = document.getElementById("intro-status");

    const STORAGE_KEY = "serbimIntroSeen";
    const DURATION = 3500;

    let finished = false;
    let animationFrame = null;

    const statuses = [
        { progress: 0, text: "INITIALIZING SYSTEM..." },
        { progress: 25, text: "LOADING INTERFACE..." },
        { progress: 50, text: "CONNECTING 3D ENGINE..." },
        { progress: 75, text: "PREPARING EXPERIENCE..." },
        { progress: 95, text: "SYSTEM READY..." }
    ];

    function finishIntro() {

        if (finished) return;

        finished = true;

        if (animationFrame !== null) {
            cancelAnimationFrame(animationFrame);
        }

        if (skipButton) {
            skipButton.disabled = true;
        }

        try {
            sessionStorage.setItem(STORAGE_KEY, "1");
        } catch (error) {}

        root.classList.remove("serbim-intro-pending");

        intro.classList.add("intro-exit");

        window.setTimeout(() => {
            intro.style.display = "none";
        }, 850);

    }

    function updateIntro(progress) {

        const value = Math.min(100, Math.floor(progress));

        if (progressBar) {
            progressBar.style.width = value + "%";
        }

        if (percentText) {
            percentText.textContent =
                String(value).padStart(2, "0") + "%";
        }

        let currentStatus = statuses[0];

        for (const status of statuses) {

            if (value >= status.progress) {
                currentStatus = status;
            }

        }

        if (statusText) {
            statusText.textContent = currentStatus.text;
        }

    }

    function startIntro() {

        const startTime = performance.now();

        function animate(currentTime) {

            if (finished) return;

            const elapsed = currentTime - startTime;

            const progress = Math.min(
                (elapsed / DURATION) * 100,
                100
            );

            updateIntro(progress);

            if (progress >= 100) {

                finishIntro();
                return;

            }

            animationFrame = requestAnimationFrame(animate);

        }

        animationFrame = requestAnimationFrame(animate);

    }

    let alreadySeen = false;

    try {
        alreadySeen = sessionStorage.getItem(STORAGE_KEY) === "1";
    } catch (error) {}

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    if (alreadySeen || reducedMotion) {

        finishIntro();
        return;

    }

    if (skipButton) {
        skipButton.addEventListener("click", finishIntro);
    }

    startIntro();

})();
