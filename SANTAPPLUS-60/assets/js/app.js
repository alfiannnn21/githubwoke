// SANTAP+ — Enhanced Interactions v3.0
document.addEventListener("DOMContentLoaded", function () {

    /* ─── Mobile menu toggle ─── */
    var toggle = document.getElementById("menuToggle");
    var nav    = document.getElementById("mainNav");
    if (toggle && nav) {
        toggle.addEventListener("click", function () {
            var open = nav.classList.toggle("open");
            toggle.setAttribute("aria-expanded", open ? "true" : "false");
        });
        nav.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", function () {
                nav.classList.remove("open");
                toggle.setAttribute("aria-expanded", "false");
            });
        });
    }


    /* ─── Sticky header: add 'scrolled' class on scroll ─── */
    var header = document.querySelector(".site-header");
    if (header) {
        function onScroll() {
            header.classList.toggle("scrolled", window.scrollY > 20);
        }
        window.addEventListener("scroll", onScroll, { passive: true });
        onScroll();
    }


    /* ─── Scroll-reveal with IntersectionObserver ─── */
    var revealEls = document.querySelectorAll(
        ".food-card, .step-card, .impact-number, .section-heading, " +
        ".hero-stats > div, .cta-box, .final-cta .container, .filter-chip, .rating-form-card"
    );

    // Add reveal class dynamically
    revealEls.forEach(function (el, i) {
        if (!el.closest(".hero")) {  // don't animate hero children (already visible)
            el.classList.add("reveal");
            // Stagger delay for grid children
            var delay = (i % 4) * 0.1;
            el.style.transitionDelay = delay + "s";
        }
    });

    if ("IntersectionObserver" in window) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add("revealed");
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });

        document.querySelectorAll(".reveal, .reveal-left, .reveal-right")
            .forEach(function (el) { observer.observe(el); });
    } else {
        // Fallback: show everything immediately
        document.querySelectorAll(".reveal, .reveal-left, .reveal-right")
            .forEach(function (el) { el.classList.add("revealed"); });
    }


    /* ─── Animated counter for hero stats & impact numbers ─── */
    function animateCounter(el, target, duration) {
        var start = 0;
        var startTime = null;

        function step(timestamp) {
            if (!startTime) startTime = timestamp;
            var progress = Math.min((timestamp - startTime) / duration, 1);
            // Ease out
            var eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = Math.floor(eased * target);
            if (progress < 1) requestAnimationFrame(step);
            else el.textContent = target;
        }
        requestAnimationFrame(step);
    }

    if ("IntersectionObserver" in window) {
        var counterObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var el = entry.target;
                    var raw = el.textContent.trim();
                    // only animate pure numbers
                    if (/^\d+$/.test(raw)) {
                        animateCounter(el, parseInt(raw, 10), 1200);
                    }
                    counterObserver.unobserve(el);
                }
            });
        }, { threshold: 0.5 });

        document.querySelectorAll(".hero-stats strong, .impact-number > *:first-child")
            .forEach(function (el) { counterObserver.observe(el); });
    }


    /* ─── Food card: prevent double-click nav spam ─── */
    document.querySelectorAll(".food-button").forEach(function (btn) {
        btn.addEventListener("click", function () {
            btn.style.pointerEvents = "none";
            btn.innerHTML = "<i class='bi bi-arrow-clockwise'></i> Membuka...";
            setTimeout(function () {
                btn.style.pointerEvents = "";
            }, 3000);
        });
    });


    /* ─── Smooth anchor scroll (for browsers that don't support scroll-behavior CSS) ─── */
    document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
        anchor.addEventListener("click", function (e) {
            var id = this.getAttribute("href").slice(1);
            var target = document.getElementById(id);
            if (target) {
                e.preventDefault();
                var offset = 80; // account for sticky header
                var top = target.getBoundingClientRect().top + window.scrollY - offset;
                window.scrollTo({ top: top, behavior: "smooth" });
            }
        });
    });


    /* ─── Ripple effect on buttons ─── */
    document.querySelectorAll(".btn, .food-button, .search-button, .filter-chip").forEach(function (btn) {
        btn.addEventListener("click", function (e) {
            var rect = btn.getBoundingClientRect();
            var ripple = document.createElement("span");
            var size = Math.max(rect.width, rect.height) * 2;
            ripple.style.cssText = [
                "position:absolute",
                "border-radius:50%",
                "pointer-events:none",
                "background:rgba(255,255,255,0.25)",
                "width:" + size + "px",
                "height:" + size + "px",
                "left:" + (e.clientX - rect.left - size / 2) + "px",
                "top:" + (e.clientY - rect.top - size / 2) + "px",
                "transform:scale(0)",
                "transition:transform 0.5s ease,opacity 0.4s ease 0.1s",
                "opacity:1",
                "z-index:10"
            ].join(";");

            var pos = window.getComputedStyle(btn).position;
            if (pos === "static") btn.style.position = "relative";
            btn.appendChild(ripple);

            requestAnimationFrame(function () {
                ripple.style.transform = "scale(1)";
                ripple.style.opacity = "0";
            });

            setTimeout(function () { ripple.remove(); }, 700);
        });
    });


    /* ─── Image lazy-load shimmer → fade in ─── */
    document.querySelectorAll("img[loading='lazy']").forEach(function (img) {
        img.style.transition = "opacity .4s ease";
        if (!img.complete) {
            img.style.opacity = "0";
            img.addEventListener("load", function () {
                img.style.opacity = "1";
            });
            img.addEventListener("error", function () {
                img.style.opacity = "0.3";
            });
        }
    });


    /* ─── Active nav link highlight based on scroll position ─── */
    var sections = document.querySelectorAll("section[id]");
    var navLinks = document.querySelectorAll(".main-nav a[href^='#']");
    if (sections.length && navLinks.length) {
        window.addEventListener("scroll", function () {
            var scrollY = window.scrollY + 120;
            sections.forEach(function (section) {
                if (
                    scrollY >= section.offsetTop &&
                    scrollY < section.offsetTop + section.offsetHeight
                ) {
                    navLinks.forEach(function (link) {
                        link.classList.remove("active-scroll");
                        if (link.getAttribute("href") === "#" + section.id) {
                            link.classList.add("active-scroll");
                        }
                    });
                }
            });
        }, { passive: true });
    }

});
