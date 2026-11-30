
document.addEventListener("DOMContentLoaded", () => {
    const canvas = document.getElementById("idCardCanvas");
    const stage = document.getElementById("lanyardStage");

    if (!canvas || !stage || typeof THREE === "undefined") return;

    const photoURL = canvas.dataset.photo;
    const adminName = canvas.dataset.name || "SERBIM ADMIN";
    const adminEmail = canvas.dataset.email || "admin@serbim.local";

    // ==========================================
    // SCENE
    // ==========================================

    const scene = new THREE.Scene();

    const camera = new THREE.PerspectiveCamera(
        35,
        1,
        0.1,
        100
    );

    camera.position.set(0, 0.1, 9);

    const renderer = new THREE.WebGLRenderer({
        canvas,
        alpha: true,
        antialias: true
    });

    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.15;

    // ==========================================
    // LIGHTING
    // ==========================================

    scene.add(new THREE.AmbientLight(0xffffff, 1.15));

    const keyLight = new THREE.DirectionalLight(0xffffff, 2.3);
    keyLight.position.set(-3, 5, 6);
    scene.add(keyLight);

    const limeLight = new THREE.PointLight(0xe5ff45, 1.5, 8);
    limeLight.position.set(3, 1, 3);
    scene.add(limeLight);

    const rimLight = new THREE.PointLight(0x8ca0ff, 1.3, 8);
    rimLight.position.set(-3, -2, -3);
    scene.add(rimLight);

    // ==========================================
    // MATERIALS
    // ==========================================

    const blackMaterial = new THREE.MeshPhysicalMaterial({
        color: 0x171a20,
        metalness: 0.42,
        roughness: 0.28,
        clearcoat: 1,
        clearcoatRoughness: 0.12
    });

    const metalMaterial = new THREE.MeshStandardMaterial({
        color: 0xc5c8ce,
        metalness: 0.92,
        roughness: 0.2
    });

    const limeMaterial = new THREE.MeshStandardMaterial({
        color: 0xe5ff45,
        metalness: 0.25,
        roughness: 0.28
    });

    // ==========================================
    // MAIN LANYARD GROUP
    // ==========================================

    const lanyard = new THREE.Group();
    scene.add(lanyard);

    // ==========================================
    // RIBBON STRAP GEOMETRY
    // ==========================================

    function createRibbon(curve, width) {
        const segments = 90;
        const positions = [];
        const uvs = [];
        const indices = [];

        for (let i = 0; i <= segments; i++) {
            const t = i / segments;
            const point = curve.getPointAt(t);
            const tangent = curve.getTangentAt(t).normalize();

            const side = new THREE.Vector3()
                .crossVectors(tangent, new THREE.Vector3(0, 0, 1))
                .normalize();

            if (side.length() < 0.1) {
                side.set(1, 0, 0);
            }

            const left = point.clone().addScaledVector(side, width / 2);
            const right = point.clone().addScaledVector(side, -width / 2);

            positions.push(
                left.x, left.y, left.z,
                right.x, right.y, right.z
            );

            uvs.push(t, 0, t, 1);

            if (i < segments) {
                const a = i * 2;
                const b = a + 1;
                const c = a + 2;
                const d = a + 3;

                indices.push(a, b, c, b, d, c);
            }
        }

        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute(
            "position",
            new THREE.Float32BufferAttribute(positions, 3)
        );

        geometry.setAttribute(
            "uv",
            new THREE.Float32BufferAttribute(uvs, 2)
        );

        geometry.setIndex(indices);
        geometry.computeVertexNormals();

        return geometry;
    }

    const strapCurve = new THREE.CatmullRomCurve3([
        new THREE.Vector3(-0.35, -0.05, 0),
        new THREE.Vector3(-0.48, 0.65, -0.02),
        new THREE.Vector3(-0.45, 1.65, -0.02),
        new THREE.Vector3(-0.22, 2.25, 0),
        new THREE.Vector3(0.22, 2.25, 0),
        new THREE.Vector3(0.45, 1.65, -0.02),
        new THREE.Vector3(0.48, 0.65, -0.02),
        new THREE.Vector3(0.35, -0.05, 0)
    ]);

    const strap = new THREE.Mesh(
        createRibbon(strapCurve, 0.19),
        new THREE.MeshStandardMaterial({
            color: 0x252a32,
            roughness: 0.82,
            metalness: 0.08,
            side: THREE.DoubleSide
        })
    );

    lanyard.add(strap);

    // Decorative lime stripe on the strap
    const stripeCurve = new THREE.CatmullRomCurve3([
        new THREE.Vector3(-0.35, -0.05, 0.012),
        new THREE.Vector3(-0.48, 0.65, 0.012),
        new THREE.Vector3(-0.45, 1.65, 0.012),
        new THREE.Vector3(-0.22, 2.25, 0.012),
        new THREE.Vector3(0.22, 2.25, 0.012),
        new THREE.Vector3(0.45, 1.65, 0.012),
        new THREE.Vector3(0.48, 0.65, 0.012),
        new THREE.Vector3(0.35, -0.05, 0.012)
    ]);

    const stripe = new THREE.Mesh(
        createRibbon(stripeCurve, 0.018),
        limeMaterial
    );

    lanyard.add(stripe);

    // ==========================================
    // METAL HOOK
    // ==========================================

    const hookGroup = new THREE.Group();
    hookGroup.position.set(0, -0.13, 0.08);
    lanyard.add(hookGroup);

    const upperRing = new THREE.Mesh(
        new THREE.TorusGeometry(0.16, 0.035, 12, 40),
        metalMaterial
    );

    upperRing.position.y = 0.02;
    hookGroup.add(upperRing);

    const lowerRing = new THREE.Mesh(
        new THREE.TorusGeometry(0.12, 0.027, 12, 36),
        metalMaterial
    );

    lowerRing.position.y = -0.19;
    hookGroup.add(lowerRing);

    const hookStem = new THREE.Mesh(
        new THREE.CylinderGeometry(0.045, 0.045, 0.17, 24),
        metalMaterial
    );

    hookStem.position.y = -0.12;
    hookGroup.add(hookStem);

    // ==========================================
    // BADGE GROUP
    // ==========================================

    const badgePivot = new THREE.Group();
    badgePivot.position.set(0, -1.48, 0.12);
    lanyard.add(badgePivot);

    const cardWidth = 1.72;
    const cardHeight = 2.35;
    const corner = 0.16;

    function roundedShape(width, height, radius) {
        const x = -width / 2;
        const y = -height / 2;

        const shape = new THREE.Shape();

        shape.moveTo(x + radius, y);
        shape.lineTo(x + width - radius, y);
        shape.quadraticCurveTo(x + width, y, x + width, y + radius);
        shape.lineTo(x + width, y + height - radius);
        shape.quadraticCurveTo(
            x + width, y + height,
            x + width - radius, y + height
        );
        shape.lineTo(x + radius, y + height);
        shape.quadraticCurveTo(
            x, y + height,
            x, y + height - radius
        );
        shape.lineTo(x, y + radius);
        shape.quadraticCurveTo(x, y, x + radius, y);

        return shape;
    }

    const cardGeometry = new THREE.ExtrudeGeometry(
        roundedShape(cardWidth, cardHeight, corner),
        {
            depth: 0.12,
            bevelEnabled: true,
            bevelSegments: 4,
            steps: 1,
            bevelSize: 0.035,
            bevelThickness: 0.025,
            curveSegments: 12
        }
    );

    cardGeometry.center();

    const cardBody = new THREE.Mesh(cardGeometry, blackMaterial);
    badgePivot.add(cardBody);

    // ==========================================
    // CARD FACE TEXTURES
    // ==========================================

    function roundedRect(ctx, x, y, width, height, radius) {
        ctx.beginPath();
        ctx.roundRect(x, y, width, height, radius);
    }

    function createFrontTexture(image) {
        const c = document.createElement("canvas");
        c.width = 700;
        c.height = 950;

        const ctx = c.getContext("2d");

        ctx.fillStyle = "#151920";
        ctx.fillRect(0, 0, c.width, c.height);

        // Lime top line
        ctx.fillStyle = "#E5FF45";
        ctx.fillRect(0, 0, 700, 13);

        ctx.fillStyle = "#E5FF45";
        ctx.font = "bold 35px Arial";
        ctx.fillText("SERBIM", 45, 75);

        ctx.fillStyle = "#85868C";
        ctx.font = "19px monospace";
        ctx.fillText("STAFF IDENTITY", 45, 108);

        // Photo frame
        roundedRect(ctx, 175, 145, 350, 390, 25);
        ctx.fillStyle = "#282D35";
        ctx.fill();

        if (image) {
            ctx.save();

            roundedRect(ctx, 185, 155, 330, 370, 18);
            ctx.clip();

            const scale = Math.max(
                330 / image.width,
                370 / image.height
            );

            const w = image.width * scale;
            const h = image.height * scale;

            ctx.drawImage(
                image,
                (330 - w) / 2 + 185,
                (370 - h) / 2 + 155,
                w,
                h
            );

            ctx.restore();
        } else {
            ctx.fillStyle = "#85868C";
            ctx.font = "30px Arial";
            ctx.fillText("NO PHOTO", 280, 350);
        }

        ctx.fillStyle = "#E5FF45";
        ctx.font = "bold 22px Arial";
        ctx.fillText("AUTHORIZED PERSONNEL", 45, 610);

        ctx.fillStyle = "#F2F0EA";
        ctx.font = "bold 43px Arial";

        let displayName = adminName.toUpperCase();

        while (
            ctx.measureText(displayName).width > 610 &&
            displayName.length > 8
        ) {
            displayName = displayName.slice(0, -1);
        }

        ctx.fillText(displayName, 45, 680);

        ctx.fillStyle = "#A4A7AE";
        ctx.font = "22px Arial";
        ctx.fillText("ADMINISTRATOR", 45, 725);

        ctx.fillStyle = "#737780";
        ctx.font = "17px monospace";
        ctx.fillText("SERBIM / ACCESS CONTROL", 45, 870);

        ctx.fillStyle = "#E5FF45";
        ctx.fillRect(45, 895, 610, 5);

        const texture = new THREE.CanvasTexture(c);
        texture.encoding = THREE.sRGBEncoding;

        return texture;
    }

    function createBackTexture() {
        const c = document.createElement("canvas");
        c.width = 700;
        c.height = 950;

        const ctx = c.getContext("2d");

        ctx.fillStyle = "#171B22";
        ctx.fillRect(0, 0, 700, 950);

        ctx.fillStyle = "#E5FF45";
        ctx.fillRect(0, 0, 700, 13);

        ctx.fillStyle = "#E5FF45";
        ctx.font = "bold 38px Arial";
        ctx.fillText("SERBIM.", 45, 100);

        ctx.fillStyle = "#F2F0EA";
        ctx.font = "bold 30px Arial";
        ctx.fillText("STAFF ACCESS CARD", 45, 230);

        ctx.fillStyle = "#A4A7AE";
        ctx.font = "20px Arial";
        ctx.fillText("This identity card belongs to", 45, 290);

        ctx.fillStyle = "#F2F0EA";
        ctx.font = "23px Arial";
        ctx.fillText(adminName, 45, 345);

        ctx.fillStyle = "#A4A7AE";
        ctx.font = "17px Arial";
        ctx.fillText(adminEmail, 45, 395);

        ctx.fillStyle = "#E5FF45";
        ctx.fillRect(45, 470, 610, 3);

        ctx.fillStyle = "#85868C";
        ctx.font = "18px monospace";
        ctx.fillText("YOUR DEVICE, OUR EXPERTISE.", 45, 540);

        ctx.fillStyle = "#A4A7AE";
        ctx.font = "16px Arial";
        ctx.fillText("PROPERTY OF SERBIM", 45, 850);

        const texture = new THREE.CanvasTexture(c);
        texture.encoding = THREE.sRGBEncoding;

        return texture;
    }

    const frontMaterial = new THREE.MeshBasicMaterial({
        map: createFrontTexture(null),
        side: THREE.DoubleSide
    });

    const backMaterial = new THREE.MeshBasicMaterial({
        map: createBackTexture(),
        side: THREE.DoubleSide
    });

    const faceGeometry = new THREE.PlaneGeometry(
        cardWidth - 0.12,
        cardHeight - 0.12
    );

    const frontFace = new THREE.Mesh(faceGeometry, frontMaterial);
    frontFace.position.z = 0.073;
    badgePivot.add(frontFace);

    const backFace = new THREE.Mesh(faceGeometry, backMaterial);
    backFace.position.z = -0.073;
    backFace.rotation.y = Math.PI;
    badgePivot.add(backFace);

    // Transparent glossy protective cover
    const cover = new THREE.Mesh(
        new THREE.PlaneGeometry(cardWidth - 0.12, cardHeight - 0.12),
        new THREE.MeshPhysicalMaterial({
            color: 0xffffff,
            transparent: true,
            opacity: 0.075,
            roughness: 0.08,
            metalness: 0.05,
            clearcoat: 1,
            side: THREE.DoubleSide,
            depthWrite: false
        })
    );

    cover.position.z = 0.079;
    badgePivot.add(cover);

    // Small metal attachment at card top
    const cardEyelet = new THREE.Mesh(
        new THREE.TorusGeometry(0.105, 0.025, 12, 32),
        metalMaterial
    );

    cardEyelet.position.set(0, cardHeight / 2 + 0.035, 0.02);
    badgePivot.add(cardEyelet);

    // ==========================================
    // LOAD ADMIN PHOTO
    // ==========================================

    const image = new Image();

    image.onload = () => {
        frontMaterial.map = createFrontTexture(image);
        frontMaterial.needsUpdate = true;
    };

    image.onerror = () => {
        console.warn("Foto Admin tidak berhasil dimuat.");
    };

    image.src = photoURL;

    // ==========================================
    // HOLOGRAPHIC HIGHLIGHT
    // ==========================================

    const holo = new THREE.Mesh(
        new THREE.PlaneGeometry(1.55, 2.18),
        new THREE.MeshBasicMaterial({
            color: 0xc9e7ff,
            transparent: true,
            opacity: 0.12,
            blending: THREE.AdditiveBlending,
            side: THREE.DoubleSide,
            depthWrite: false
        })
    );

    holo.position.z = 0.087;
    badgePivot.add(holo);

    // ==========================================
    // POINTER INTERACTION
    // ==========================================

    let pointerDown = false;
    let moved = false;
    let startX = 0;
    let startY = 0;
    let previousX = 0;
    let previousY = 0;

    let velocityX = 0;
    let velocityY = 0;

    let targetX = 0;
    let targetY = 0;

    let flipped = false;
    let flipTarget = 0;

    let pointerX = 0;
    let pointerY = 0;

    stage.addEventListener("pointerdown", (event) => {
        pointerDown = true;
        moved = false;

        startX = previousX = event.clientX;
        startY = previousY = event.clientY;

        stage.setPointerCapture(event.pointerId);
    });

    stage.addEventListener("pointermove", (event) => {
        const rect = stage.getBoundingClientRect();

        pointerX = (event.clientX - rect.left) / rect.width;
        pointerY = (event.clientY - rect.top) / rect.height;

        if (!pointerDown) return;

        const dx = event.clientX - previousX;
        const dy = event.clientY - previousY;

        if (
            Math.abs(event.clientX - startX) > 4 ||
            Math.abs(event.clientY - startY) > 4
        ) {
            moved = true;
        }

        targetY += dx * 0.008;
        targetX += dy * 0.006;

        targetX = THREE.MathUtils.clamp(targetX, -0.75, 0.75);
        targetY = THREE.MathUtils.clamp(targetY, -1.1, 1.1);

        velocityY = dx * 0.003;
        velocityX = dy * 0.002;

        previousX = event.clientX;
        previousY = event.clientY;
    });

    function releasePointer() {
        if (!pointerDown) return;

        pointerDown = false;

        if (!moved) {
            flipped = !flipped;
            flipTarget = flipped ? Math.PI : 0;
        }
    }

    stage.addEventListener("pointerup", releasePointer);
    stage.addEventListener("pointercancel", () => {
        pointerDown = false;
    });

    stage.addEventListener("lostpointercapture", () => {
        pointerDown = false;
    });

    // ==========================================
    // RESIZE
    // ==========================================

    function resize() {
        const width = stage.clientWidth;
        const height = stage.clientHeight;

        if (!width || !height) return;

        renderer.setSize(width, height, false);

        camera.aspect = width / height;
        camera.position.z = width < 600 ? 10.5 : 9;
        camera.updateProjectionMatrix();
    }

    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(stage);
    resize();

    // ==========================================
    // ANIMATION
    // ==========================================

    const clock = new THREE.Clock();

    function animate() {
        requestAnimationFrame(animate);

        const time = clock.getElapsedTime();

        if (!pointerDown) {
            targetY += velocityY;
            targetX += velocityX;

            velocityY *= 0.94;
            velocityX *= 0.94;

            targetX += -targetX * 0.006;
            targetY += -targetY * 0.006;
        }

        const idleSwing = pointerDown
            ? 0
            : Math.sin(time * 1.1) * 0.025;

        lanyard.rotation.x += (
            targetX + Math.sin(time * 0.7) * 0.025
            - lanyard.rotation.x
        ) * 0.08;

        lanyard.rotation.y += (
            targetY + idleSwing
            - lanyard.rotation.y
        ) * 0.08;

        lanyard.position.y = Math.sin(time * 1.15) * 0.045;

        badgePivot.rotation.y += (
            flipTarget - badgePivot.rotation.y
        ) * 0.12;

        // Follow pointer with holographic light
        holo.position.x += (
            (pointerX - 0.5) * 0.22 - holo.position.x
        ) * 0.08;

        holo.position.y += (
            (0.5 - pointerY) * 0.3 - holo.position.y
        ) * 0.08;

        holo.rotation.z = (pointerX - 0.5) * 0.18;

        renderer.render(scene, camera);
    }

    animate();
});
