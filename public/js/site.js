document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const siteHeader = document.querySelector('.site-header');
    const scrollProgress = document.querySelector('[data-scroll-progress]');
    const heroSlidesContainer = document.querySelector('.hero-slides');
    let scrollFrameScheduled = false;
    let headerIsScrolled = false;

    const updateScrollEffects = () => {
        if (scrollFrameScheduled) {
            return;
        }

        scrollFrameScheduled = true;

        window.requestAnimationFrame(() => {
            const isScrolled = window.scrollY > 24;

            if (siteHeader && isScrolled !== headerIsScrolled) {
                siteHeader.classList.toggle('is-scrolled', isScrolled);
                headerIsScrolled = isScrolled;
            }

            if (scrollProgress) {
                const scrollableHeight = document.documentElement.scrollHeight - window.innerHeight;
                const progress = scrollableHeight > 0
                    ? Math.min(Math.max(window.scrollY / scrollableHeight, 0), 1)
                    : 0;

                scrollProgress.style.transform = `scaleX(${progress})`;
            }

            if (heroSlidesContainer && !prefersReducedMotion) {
                const parallaxOffset = -Math.min(Math.max(window.scrollY, 0) * 0.06, 20);

                heroSlidesContainer.style.setProperty('--hero-parallax', `${parallaxOffset}px`);
            }

            scrollFrameScheduled = false;
        });
    };

    updateScrollEffects();
    window.addEventListener('scroll', updateScrollEffects, { passive: true });
    window.addEventListener('resize', updateScrollEffects);

    const revealSelector = [
        '.home-hero-copy',
        '.section-heading',
        '.indicator-intro',
        '.indicator-card',
        '.product-tile',
        '.advantage-item',
        '.why-copy',
        '.why-image',
        '.page-hero h1',
        '.value-item',
        '.history-layout > *',
        '.team-card',
        '.activity-card',
        '.sustainability-copy',
        '.exhibition-grid img',
        '.facility-card',
        '.capacity-feature-copy',
        '.capacity-feature > img',
        '.capacity-card',
        '.certification-layout > *',
        '.certificate-card',
        '.catalog-heading',
        '.catalog-tabs',
        '.catalog-item',
        '.contact-intro',
        '.contact-methods article',
        '.contact-map-section',
        '.contact-form-section',
        '.contact-form-heading',
        '.contact-form-card',
        '.contact-aside-card',
        '.partner-cta-inner > *',
        '.news-section',
    ].join(',');
    const revealTargets = [...document.querySelectorAll(revealSelector)];

    if (
        revealTargets.length > 0
        && !prefersReducedMotion
        && 'IntersectionObserver' in window
    ) {
        const revealIndexes = new Map();
        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -24px 0px' });

        revealTargets.forEach((target) => {
            const parent = target.parentElement;
            const index = revealIndexes.get(parent) || 0;
            revealIndexes.set(parent, index + 1);
            target.classList.add('scroll-reveal');
            target.style.setProperty('--reveal-delay', `${Math.min(index, 4) * 70}ms`);
            revealObserver.observe(target);
        });
    }

    const countUpTargets = [...document.querySelectorAll('[data-count-up]')];

    if (countUpTargets.length > 0 && !prefersReducedMotion && 'IntersectionObserver' in window) {
        const counterObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }

                const counter = entry.target;
                const finalText = counter.textContent.trim();
                const numberMatch = finalText.match(/^(.*?)(\d+(?:[,\s\u00a0\u202f]+\d+)*)(.*)$/);

                if (!numberMatch) {
                    throw new Error('Count-up value must contain a formatted number.');
                }

                const prefix = numberMatch[1];
                const targetValue = Number(numberMatch[2].replace(/\D/g, ''));

                if (!Number.isSafeInteger(targetValue)) {
                    throw new Error('Count-up value must be a safe integer.');
                }

                const suffix = numberMatch[3];
                const formatterLocale = document.documentElement.lang === 'ru'
                    ? 'ru-RU'
                    : (document.documentElement.lang === 'uz' ? 'uz-UZ' : 'en-US');
                const formatter = new Intl.NumberFormat(formatterLocale, {
                    useGrouping: !counter.hasAttribute('data-count-up-plain'),
                });
                const startedAt = performance.now();

                const animateCounter = (currentTime) => {
                    const progress = Math.min((currentTime - startedAt) / 1400, 1);
                    const easedProgress = 1 - Math.pow(1 - progress, 3);

                    counter.textContent = `${prefix}${formatter.format(Math.round(targetValue * easedProgress))}${suffix}`;

                    if (progress < 1) {
                        window.requestAnimationFrame(animateCounter);
                    } else {
                        counter.textContent = finalText;
                    }
                };

                observer.unobserve(counter);
                window.requestAnimationFrame(animateCounter);
            });
        }, { threshold: 0.6 });

        countUpTargets.forEach((counter) => counterObserver.observe(counter));
    }

    const menuToggle = document.querySelector('[data-menu-toggle]');
    const mobileMenu = document.querySelector('[data-mobile-menu]');
    const menuClose = document.querySelector('[data-menu-close]');

    if (menuToggle && mobileMenu) {
        const setMenuOpen = (isOpen) => {
            mobileMenu.hidden = !isOpen;
            menuToggle.setAttribute('aria-expanded', String(isOpen));
            document.body.classList.toggle('menu-open', isOpen);
        };

        menuToggle.addEventListener('click', () => {
            setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
        });
        menuClose?.addEventListener('click', () => setMenuOpen(false));
        mobileMenu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setMenuOpen(false));
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                setMenuOpen(false);
            }
        });
    }

    const heroSlides = [...document.querySelectorAll('[data-hero-slide]')];
    const heroDots = [...document.querySelectorAll('[data-hero-dot]')];
    let activeHeroSlide = 0;

    const showHeroSlide = (index) => {
        if (heroSlides.length === 0) {
            return;
        }

        activeHeroSlide = index % heroSlides.length;
        heroSlides.forEach((slide, slideIndex) => {
            slide.classList.toggle('is-active', slideIndex === activeHeroSlide);
        });
        heroDots.forEach((dot, dotIndex) => {
            dot.classList.toggle('is-active', dotIndex === activeHeroSlide);
        });
    };

    heroDots.forEach((dot) => {
        dot.addEventListener('click', () => showHeroSlide(Number(dot.dataset.heroDot)));
    });

    if (heroSlides.length > 1) {
        window.setInterval(() => showHeroSlide(activeHeroSlide + 1), 6500);
    }

    const videoOpenButton = document.querySelector('[data-video-open]');

    if (videoOpenButton) {
        const videoDialog = document.querySelector('[data-video-dialog]');
        const videoFrame = videoDialog?.querySelector('[data-video-frame]');
        const videoCloseButton = videoDialog?.querySelector('[data-video-close]');

        if (
            !(videoDialog instanceof HTMLDialogElement)
            || !(videoFrame instanceof HTMLIFrameElement)
            || !videoCloseButton
        ) {
            throw new Error('Home video dialog is missing required elements.');
        }

        videoOpenButton.addEventListener('click', () => {
            const videoUrl = new URL(videoOpenButton.dataset.videoSrc || 'about:blank', window.location.href);

            if (videoUrl.protocol.startsWith('http') && !videoUrl.searchParams.has('playsinline')) {
                videoUrl.searchParams.set('playsinline', '1');
            }

            videoFrame.src = videoUrl.href;
            videoDialog.showModal();
        });

        videoCloseButton.addEventListener('click', () => videoDialog.close());
        videoDialog.addEventListener('click', (event) => {
            if (event.target === videoDialog) {
                videoDialog.close();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && videoDialog.open) {
                event.preventDefault();
                videoDialog.close();
            }
        });
        videoDialog.addEventListener('close', () => {
            videoFrame.src = 'about:blank';
        });
    }

    const productCategoryButtons = [...document.querySelectorAll('[data-product-category]')];
    const productGalleries = [...document.querySelectorAll('[data-product-gallery]')];

    productCategoryButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const selectedGallery = button.dataset.productCategory;

            productCategoryButtons.forEach((categoryButton) => {
                const isSelected = categoryButton === button;
                categoryButton.classList.toggle('is-active', isSelected);
                categoryButton.setAttribute('aria-selected', String(isSelected));
            });

            productGalleries.forEach((gallery) => {
                gallery.hidden = gallery.dataset.productGallery !== selectedGallery;
            });
        });
    });

    document.querySelectorAll('[data-facility-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            document.getElementById(trigger.dataset.facilityOpen)?.showModal();
        });
    });

    const closeFacilityDialog = (dialog) => {
        if (!dialog.open || dialog.classList.contains('is-closing')) {
            return;
        }

        if (prefersReducedMotion) {
            dialog.close();
            return;
        }

        dialog.classList.add('is-closing');
        window.setTimeout(() => {
            dialog.classList.remove('is-closing');
            dialog.close();
        }, 260);
    };

    document.querySelectorAll('.facility-dialog').forEach((dialog) => {
        dialog.querySelector('[data-facility-close]')?.addEventListener('click', () => closeFacilityDialog(dialog));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                closeFacilityDialog(dialog);
            }
        });
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            closeFacilityDialog(dialog);
        });
    });

    const imageViewer = document.querySelector('[data-image-viewer]');
    const viewerImage = document.querySelector('[data-image-viewer-image]');

    document.querySelectorAll('[data-catalog-image]').forEach((item) => {
        item.addEventListener('click', () => {
            if (!imageViewer || !viewerImage) {
                return;
            }

            viewerImage.src = item.dataset.catalogImage;
            viewerImage.alt = item.querySelector('img')?.alt || '';
            imageViewer.hidden = false;
            document.body.classList.add('menu-open');
        });
    });

    document.querySelectorAll('[data-image-viewer-close]').forEach((button) => {
        button.addEventListener('click', () => {
            if (imageViewer) {
                imageViewer.hidden = true;
                document.body.classList.remove('menu-open');
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && imageViewer && !imageViewer.hidden) {
            imageViewer.hidden = true;
            document.body.classList.remove('menu-open');
        }
    });

    const contactForm = document.querySelector('[data-contact-form]');

    const supportsHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    if (!supportsHover) {
        document.addEventListener('touchstart', () => {}, { passive: true });
    }

    if (!supportsHover && !prefersReducedMotion && 'IntersectionObserver' in window) {
        const touchEffectSelector = [
            '.indicator-card',
            '.advantage-item',
            '.value-item',
            '.activity-card',
            '.capacity-card',
            '.capacity-feature',
            '.certificate-card',
            '.team-card',
            '.facility-card',
            '.product-tile',
            '.news-card',
            '.catalog-item',
            '.exhibition-photo',
            '.contact-methods article',
            '.contact-aside-card',
            '.partner-phone',
        ].join(',');
        const touchEffectObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => entry.target.classList.toggle('is-touch-active', entry.isIntersecting));
        }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });

        document.querySelectorAll(touchEffectSelector).forEach((element) => touchEffectObserver.observe(element));
    }
    const contactNotice = document.querySelector('.contact-success-top')
        || document.querySelector('.contact-form-card .form-error');

    if (contactNotice) {
        window.requestAnimationFrame(() => {
            contactNotice.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: contactNotice.classList.contains('contact-success-top') ? 'start' : 'center',
            });
        });
    }
    const captchaImage = contactForm?.querySelector('[data-captcha-image]');
    const captchaInput = contactForm?.querySelector('[name="captcha"]');

    const refreshCaptcha = () => {
        if (!captchaImage) {
            return;
        }

        const base = captchaImage.getAttribute('src').split('?')[0];
        captchaImage.classList.add('is-loading');
        captchaImage.src = `${base}?t=${Date.now()}`;
        captchaImage.addEventListener('load', () => captchaImage.classList.remove('is-loading'), { once: true });

        if (captchaInput) {
            captchaInput.value = '';
            captchaInput.focus();
        }
    };

    contactForm?.querySelector('[data-captcha-refresh]')?.addEventListener('click', refreshCaptcha);

    if (contactForm && captchaInput) {
        captchaInput.addEventListener('input', () => {
            captchaInput.value = captchaInput.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 5);
        });

        if (contactForm.closest('.contact-form-card')?.querySelector('.form-error')) {
            refreshCaptcha();
        }
    }

    const analyticsConsent = document.querySelector('[data-analytics-consent]');
    const analyticsSettingsButton = analyticsConsent?.querySelector('[data-analytics-settings]');
    const analyticsSettingsPanel = analyticsConsent?.querySelector('[data-analytics-settings-panel]');
    const analyticsOption = analyticsConsent?.querySelector('[data-analytics-option]');

    const saveAnalyticsConsent = async (decision) => {
        if (!analyticsConsent) {
            return;
        }

            const endpoint = analyticsConsent.dataset.endpoint;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            if (!endpoint || !csrfToken) {
                return;
            }

            analyticsConsent.classList.add('is-saving');

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        decision,
                    }),
                });

                if (!response.ok) {
                    throw new Error('Unable to save analytics preference.');
                }

                analyticsConsent.remove();

                if (decision === 'accepted') {
                    window.location.reload();
                }
            } catch {
                analyticsConsent.classList.remove('is-saving');
            }
    };

    analyticsSettingsButton?.addEventListener('click', () => {
        if (!analyticsSettingsPanel) {
            return;
        }

        analyticsSettingsPanel.hidden = !analyticsSettingsPanel.hidden;
        analyticsSettingsButton.setAttribute('aria-expanded', String(!analyticsSettingsPanel.hidden));
    });
    analyticsConsent?.querySelector('[data-analytics-accept]')?.addEventListener('click', () => {
        saveAnalyticsConsent('accepted');
    });
    analyticsConsent?.querySelector('[data-analytics-save]')?.addEventListener('click', () => {
        saveAnalyticsConsent(analyticsOption?.checked ? 'accepted' : 'declined');
    });

    const assistant = document.querySelector('[data-site-assistant]');
    const assistantToggle = assistant?.querySelector('[data-assistant-toggle]');
    const assistantPanel = assistant?.querySelector('[data-assistant-panel]');
    const assistantClose = assistant?.querySelector('[data-assistant-close]');
    const assistantForm = assistant?.querySelector('[data-assistant-form]');
    const assistantMessages = assistant?.querySelector('[data-assistant-messages]');
    const assistantSuggestions = assistant?.querySelector('[data-assistant-suggestions]');
    const assistantInput = assistantForm?.querySelector('[name="question"]');
    let assistantCloseTimer;

    const setAssistantOpen = (isOpen) => {
        if (!assistantPanel || !assistantToggle) {
            return;
        }

        assistantToggle.setAttribute('aria-expanded', String(isOpen));
        window.clearTimeout(assistantCloseTimer);

        if (isOpen) {
            assistantPanel.hidden = false;
            assistant.classList.add('is-open');
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    assistantPanel.classList.add('is-visible');
                    assistantInput?.focus();
                    assistantMessages?.scrollTo({ top: assistantMessages.scrollHeight, behavior: 'smooth' });
                });
            });

            return;
        }

        assistantPanel.classList.remove('is-visible');
        assistant.classList.remove('is-open');
        assistantCloseTimer = window.setTimeout(() => {
            assistantPanel.hidden = true;
        }, prefersReducedMotion ? 0 : 260);
    };

    const appendAssistantMessage = (text, isBot = false, actions = []) => {
        if (!assistantMessages) {
            return;
        }

        const message = document.createElement('div');
        message.className = `assistant-message ${isBot ? 'is-bot' : 'is-user'}`;
        const messageText = document.createElement('p');
        messageText.textContent = text;
        message.append(messageText);

        if (isBot && actions.length > 0) {
            const actionList = document.createElement('div');
            actionList.className = 'assistant-actions';

            actions.forEach((action) => {
                if (!action || typeof action.label !== 'string' || typeof action.url !== 'string') {
                    return;
                }

                const actionLink = document.createElement('a');
                actionLink.href = action.url;
                actionLink.textContent = action.label;
                actionLink.append(' ');
                actionLink.insertAdjacentHTML('beforeend', '<svg class="arrow-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 18 18 6M8 6h10v10"/></svg>');
                actionList.append(actionLink);
            });

            message.append(actionList);
        }

        assistantMessages.append(message);
        assistantMessages.scrollTo({ top: assistantMessages.scrollHeight, behavior: 'smooth' });
    };

    assistantToggle?.addEventListener('click', () => {
        if (assistantPanel?.hidden) {
            setAssistantOpen(true);
        }
    });
    assistantClose?.addEventListener('click', () => setAssistantOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && assistantPanel && !assistantPanel.hidden) {
            event.preventDefault();
            setAssistantOpen(false);
            assistantToggle?.focus();
        }
    });
    assistantSuggestions?.querySelectorAll('[data-assistant-question]').forEach((button) => {
        button.addEventListener('click', () => {
            if (assistantInput) {
                assistantInput.value = button.dataset.assistantQuestion || '';
                assistantForm?.requestSubmit();
            }
        });
    });

    assistantForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const question = assistantInput?.value.trim();
        const endpoint = assistant?.dataset.endpoint;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const submitButton = assistantForm.querySelector('button[type="submit"]');

        if (!question || !endpoint || !csrfToken || !submitButton) {
            return;
        }

        appendAssistantMessage(question);
        assistantInput.value = '';
        submitButton.disabled = true;
        assistantSuggestions?.setAttribute('hidden', '');

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    question,
                    website: assistantForm.querySelector('[name="website"]')?.value || '',
                }),
            });
            const payload = await response.json();

            if (!response.ok) {
                throw new Error(payload.message || Object.values(payload.errors || {}).flat()[0] || 'Assistant request failed.');
            }

            appendAssistantMessage(payload.answer, true, payload.actions || []);
        } catch (error) {
            appendAssistantMessage(error instanceof Error
                ? error.message
                : (document.documentElement.lang === 'en'
                    ? 'The assistant could not send a response.'
                    : (document.documentElement.lang === 'uz'
                        ? 'Yordamchi javob yubora olmadi.'
                        : 'Помощник не смог отправить ответ.')), true);
        } finally {
            submitButton.disabled = false;
            assistantInput.focus();
        }
    });
});
