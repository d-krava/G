/*!
 * SPDX-FileCopyrightText: 2023 Syndicat mixte Gironde Numérique
 *
 * SPDX-License-Identifier: Apache-2.0
 */

/**
 * Provide useful methods commonly used by several Gironde Numerique services apps
 */
class GirNum {

    initialised = false;

    constructor() {
        if (['interactive', 'complete'].includes(document.readyState)) {
            this.addMessageTemplateToDom();
            this.bindFlashMessageDismiss();
            this.bindsFeedbackOnAjaxModalFormSubmission();
            this.initialised = true;
        } else {
            document.onreadystatechange = function () {
                if (['interactive', 'complete'].includes(document.readyState) && !this.initialised) {
                    this.addMessageTemplateToDom();
                    this.bindFlashMessageDismiss();
                    this.bindsFeedbackOnAjaxModalFormSubmission();
                    this.initialised = true;
                }
            }.bind(this)
        }
    }

    //Binds feedback handing on modal ajax form submission
    bindsFeedbackOnAjaxModalFormSubmission = () => {
        $(document).ajaxSend(function (event, jqxhr, settings) {
            if ('gnSubmitFeedbackModal' in settings && settings.gnSubmitFeedbackModal) {
                this.handleSubmitFeedbackStart(event);
            }
        }.bind(this));
        $(document).ajaxSuccess(function (event, jqxhr, settings) {
            this.handleSubmitFeedbackStop(settings);
        }.bind(this));
        $(document).ajaxComplete(function (event, jqxhr, settings) {
            this.handleSubmitFeedbackStop(settings);
        }.bind(this));

        $(document).ajaxError(function (event, jqxhr, settings) {
            this.handleSubmitFeedbackStop(settings);
        }.bind(this));
    }


    /**
     * To fix left and right key navigation inside input and textarea.
     * Because it is trapped by dsfr tab component on .fr-tabs container
     * @see https://gouvfr.atlassian.net/servicedesk/customer/portal/1/DSFR-741
     */
    fixDsfrInputNavigationInTabComponents = () => {
        const inputElements = document.querySelectorAll('.fr-tabs input[type], .fr-tabs textarea');

        const keyCodesToFix = [
            window.dsfr.core.KeyCodes.LEFT,
            window.dsfr.core.KeyCodes.RIGHT,
            window.dsfr.core.KeyCodes.HOME,
            window.dsfr.core.KeyCodes.END
        ];

        inputElements.forEach((inputElement) => {
            inputElement.addEventListener('keydown', (e) => {
                if (keyCodesToFix.includes(e.keyCode)) {
                    e.stopPropagation();
                }
            });
        });
    }

    /**
     * To fix modal behaviour since DSFR 1.6.0, where <dialog> inside tab-panel are displayed inside tab-panel and not screen wide.
     * @see https://gouvfr.atlassian.net/servicedesk/customer/portal/1/DSFR-820
     * Also, focus in not handled correctly
     * @see https://github.com/GouvernementFR/dsfr/issues/614
     * Putting the dialog outside de tab-panel (just before body ending) fixes this.
     */
    fixDsfrModalInTabComponents = () => {
        const tabPanelDialogs = document.querySelectorAll('.fr-tabs__panel dialog');
        tabPanelDialogs.forEach((dialog) => {
            document.body.appendChild(dialog);
        });
    }

    /**
     * Marks the most appropriate main nav link as aria-current based on the
     * current location pathname.
     *
     * Matching strategy:
     *  - Each link contributes its own pathname plus any space-separated
     *    pathnames declared via the `data-nav-match` attribute.
     *  - The homepage pattern ("/" or "") only ever matches when the user is
     *    actually on the homepage (no implicit fallback).
     *  - Other patterns match either exactly or as a prefix on a segment
     *    boundary (so "/user" never matches "/users-administration").
     *  - Among candidates, exact matches beat prefix matches; among prefix
     *    matches, more path segments wins, then longer pattern.
     *  - When nothing matches, the link annotated with `data-nav-default`
     *    (if any) is highlighted.
     */
    setCurrentMainNavLink = () => {
        try {
            // Match kinds, ordered by preference. Higher wins during the sort.
            const KIND_EXACT = 2;
            const KIND_PREFIX = 1;
            const KIND_NONE = -1;

            // Canonicalize a path so two equivalent paths compare equal:
            //  - lowercase (case-insensitive routes)
            //  - drop trailing slashes ("/admin/" === "/admin")
            //  - empty string is treated as the root "/"
            const normalize = (path) => {
                const stripped = (path || '').toLowerCase().replace(/\/+$/, '');
                return stripped === '' ? '/' : stripped;
            };

            // Number of meaningful URL segments. Used as the primary specificity
            // signal so that "/a/b/c" (3) beats "/a/b" (2) regardless of length.
            // The root "/" intentionally yields 0 since it has no segment.
            const segmentCount = (path) => path === '/' ? 0 : path.split('/').filter(Boolean).length;

            const here = normalize(window.location.pathname);

            // Decide whether a pattern matches the current location, and how
            // specifically. Returns { kind, segs?, len? }.
            // Special case: the root "/" never participates in prefix matches,
            // otherwise the homepage link would claim every page on the site.
            const score = (pattern) => {
                const p = normalize(pattern);
                if (p === '/') {
                    return here === '/' ? { kind: KIND_EXACT, segs: 0, len: 1 } : { kind: KIND_NONE };
                }
                if (here === p) {
                    return { kind: KIND_EXACT, segs: segmentCount(p), len: p.length };
                }
                // Prefix check on a segment boundary: appending "/" to both
                // sides prevents "/user" from matching "/users-administration".
                if ((here + '/').startsWith(p + '/')) {
                    return { kind: KIND_PREFIX, segs: segmentCount(p), len: p.length };
                }
                return { kind: KIND_NONE };
            };

            // Step 1 — Build the list of candidate (link, score) pairs.
            // Each link contributes its own pathname plus any space-separated
            // patterns declared via `data-nav-match` (used for routes that
            // don't share their URL with the link's href, e.g. /administrateur/*
            // claimed by an /administration/* link).
            const links = Array.from(document.querySelectorAll('#navigation-main-menu a.fr-nav__link'));
            const candidates = [];

            for (const link of links) {
                let ownPath;
                try {
                    // Resolve against the page origin so absolute hrefs (with
                    // domain) and relative hrefs both reduce to a pathname.
                    ownPath = new URL(link.href, window.location.origin).pathname;
                } catch (_) {
                    ownPath = link.getAttribute('href') || '';
                }

                const extra = (link.dataset.navMatch || '').split(/\s+/).filter(Boolean);
                for (const pattern of [ownPath, ...extra]) {
                    const s = score(pattern);
                    if (s.kind !== KIND_NONE) {
                        candidates.push({ link, kind: s.kind, segs: s.segs, len: s.len });
                    }
                }
            }

            // Step 2 — Rank candidates: exact match first, then deepest path,
            // then longest pattern as a final tiebreaker.
            candidates.sort((a, b) =>
                (b.kind - a.kind) ||
                (b.segs - a.segs) ||
                (b.len - a.len)
            );

            // Step 3 — Pick the winner, or fall back to the link explicitly
            // marked `data-nav-default` if nothing matched. If neither exists,
            // we leave the menu without any aria-current rather than guessing.
            const chosen = candidates[0]?.link
                || document.querySelector('#navigation-main-menu a.fr-nav__link[data-nav-default]');

            if (!chosen) {
                return;
            }
            chosen.setAttribute('aria-current', 'true');

            // Step 4 — If the chosen link sits inside a collapsible submenu,
            // also mark the toggle button so the top-level entry appears active.
            const inSubMenu = chosen.closest('.fr-menu');
            if (inSubMenu?.id) {
                document
                    .querySelector('button[aria-controls="' + inSubMenu.id + '"]')
                    ?.setAttribute('aria-current', 'true');
            }
        } catch (error) {
            console.error(error);
        }
    }

    /**
     * Prevents non "primary button" to submit form.
     *
     * Typiquement dans :
     *  - toutes les modales, le bouton annuler ne doit pas soumettre le formulaire,
     *  - Gaapse (Mon compte), le formulaire encapsule les 3 onglets où la navigation est faite par des boutons,
     *  - API Open Data (Mon compte), le buton "copier" en bout de ligne ne soit pas soumettre le formulaire de régéneration des Identifiants API token
     **/
    preventNonPrimaryButtonToSubmitForm = () => {
        document.querySelectorAll('button.fr-btn--secondary, button.fr-btn--tertiary, button.fr-tabs__tab, button[data-toggle="tooltip"]').forEach((nonPrimaryButton) => {
            nonPrimaryButton.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
            });
        });
    }

    handleActiveTabFocusOnReload = () => {
        const panels = [...document.querySelectorAll('.fr-tabs__panel')]
            .filter((panel) => !panel.closest('dialog'));
        // Scope by pathname so /configuration does not restore a panel id from another page.
        // Drop the legacy global key that kept Firefox stuck on a broken Applications restore.
        const storageKey = 'activeTab:' + window.location.pathname;
        localStorage.removeItem('activeTab');
        const savedTabId = localStorage.getItem(storageKey);

        const persist = (event) => {
            if (event.target !== event.currentTarget) {
                return;
            }

            localStorage.setItem(storageKey, event.currentTarget.id);
            /* refs #26 : prevent hiding messages when disclosing defaut tab on load */
            if (!('gnSettingDefaultTab' in document.body.dataset)) {
                this.hideMessages();
            }
        };

        const restore = () => {
            const activeTabElem = savedTabId ? document.getElementById(savedTabId) : null;
            if (activeTabElem?.classList.contains('fr-tabs__panel') && !activeTabElem.closest('dialog')) {
                const tabPanel = window.dsfr(activeTabElem)?.tabPanel;
                if (tabPanel) {
                    document.body.dataset.gnSettingDefaultTab = true;
                    tabPanel.disclose();
                    delete document.body.dataset.gnSettingDefaultTab;
                }
            }

            panels.forEach((panel) => panel.addEventListener('dsfr.disclose', persist));
        };

        // DSFR sélectionne l'onglet initial sur une frame ultérieure. On restaure après cette passe.
        requestAnimationFrame(() => requestAnimationFrame(restore));
    }

    getFieldValidationContext = (el) => {
        const formElemGroup = el.closest('div.fr-input-group, div.fr-select-group, fieldset.fr-fieldset');

        let elType = 'input';
        let elTypeGroup = 'input-group';
        try {
            if (formElemGroup.classList.contains('fr-select-group')) {
                elType = 'select';
                elTypeGroup = 'select-group';
            }

            if (formElemGroup.classList.contains('fr-fieldset')) {
                elType = false;
                elTypeGroup = 'fieldset';
            }
        } catch (e) {
            console.log('Groupe d\'input non géré.', e, formElemGroup, el);
        }
        return [formElemGroup, elType, elTypeGroup];
    }

    handleFieldValidationClasses(htmlElem, elementType, validity) {
        const removeSuffix = validity ? 'error' : 'valid';
        const addSuffix = validity ? 'valid' : 'error';
        if (elementType) {
            htmlElem.classList.remove('fr-' + elementType + '--' + removeSuffix);
            htmlElem.classList.add('fr-' + elementType + '--' + addSuffix);
        }
    }

    handleFieldValidationMessage = (elemGroup, validity) => {
        const displayValue = validity ? 'none' : 'block';
        for (const error of elemGroup.getElementsByClassName('fr-error-text')) {
            error.style.display = displayValue;
        }
    }

    handleFieldValidation = (el) => {
        let formElemGroup, elType, elTypeGroup;
        [formElemGroup, elType, elTypeGroup] = this.getFieldValidationContext(el)
        this.handleFieldValidationClasses(el, elType, el.checkValidity());
        this.handleFieldValidationClasses(formElemGroup, elTypeGroup, el.checkValidity());
        this.handleFieldValidationMessage(formElemGroup, el.checkValidity());
    }


    // Form validation control
    handleFormValidationControl = () => {
        'use strict';
        const forms = document.querySelectorAll('.needs-validation');
        forms.forEach((form) => {

            form.addEventListener('submit', (event) => {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                } else {
                    if (!form.classList.contains('ajax-form') && form.hasAttribute('action')) {
                        this.handleSubmitFeedbackStart(event);
                    }
                }

                for (const el of form.querySelectorAll('[required], [gn-validate]')) {
                    this.handleFieldValidation(el);
                }
                this.displayTabbedFormValidationStatus(form);
            }, false);
        });
        // Ajax form validation control
        const ajaxForms = document.querySelectorAll('.ajax-form');
        ajaxForms.forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (form.checkValidity()) {
                    $.ajax({
                        url: $(form).attr('action'),
                        method: $(form).attr('method'),
                        gnSubmitFeedbackModal: true,
                        data: $(form).serialize(),
                        success: function (data) {
                            this.displayMessage(data.state, data.message);
                            this.closeModal($(form).closest('.fr-modal').attr('id'));

                            // Clear form
                            $(form).removeClass('was-validated');
                            $(form).find(':text, select').val('').end().find(':checked').prop('checked', false);
                            $(form).find('textarea').val('');

                            // If a boostrap-table (or more, comma separated) is associated to the form
                            if ($(form).data('table-refresh')) {
                                $(form).data('table-refresh').split(',').map(el => el.trim()).forEach(refreshId => {
                                    $('#' + refreshId).bootstrapTable('refresh');
                                })
                            }
                        }.bind(this),
                        error: function (jqXHR, textStatus, errorThrown) {
                            this.displayMessage(textStatus, errorThrown);
                            this.closeModal($(form).closest('.fr-modal').attr('id'));
                        }.bind(this)
                    });
                }
                event.preventDefault();
                event.stopPropagation();
            }, false);
        });

        const formsNoAjaxNoValidationNeed = document.querySelectorAll("form:not(.ajax-form):not(.needs-validation)");
        formsNoAjaxNoValidationNeed.forEach((form) => {
            form.addEventListener('submit', (event) => {
                this.handleSubmitFeedbackStart(event);
            });
        });

    }

    /* disables element (button) and keep initial 'disabled' state */
    handleInitialDisabledState = (index, elem) => {
        if (elem.hasAttribute('disabled')) {
            elem.setAttribute('data-gn-initial-disabled', 'disabled');
        }
        elem.setAttribute('disabled', true);
    }

    handleSubmitFeedbackStart = (event) => {
        const $opendModalFooterButtons = $('.fr-modal--opened').find('.fr-modal__footer .fr-btns-group');
        const $targetButtons = $(event.submitter).parents('.fr-btns-group');

        if ($(event.submitter).parents('form[data-gn-prevent-submit-feedback]')) {
            return;
        }

        if ($opendModalFooterButtons.length) { //Cas d'une modale
            if (!$opendModalFooterButtons.find('.gn-ajax-loading').length) {
                $('.fr-modal--opened').attr('data-gn-submitted', 'true');

                $('.fr-modal--opened').find('.fr-btn').each(this.handleInitialDisabledState);

                $('.fr-modal--opened').find('.fr-modal__footer .fr-btns-group').append('<li class="gn-ajax-loading"><div class="gn-spinner" role="status" aria-hidden="true"></div><p class="gn-ajax-loading--message">Action en cours, merci de patienter.</span></li>');

            }
        } else if ($(event.target).prop('nodeName') === 'FORM' && $targetButtons.length) {
            $(event.target).find('.fr-btn').each(this.handleInitialDisabledState);
            $targetButtons.prepend('<li class="gn-ajax-loading"><div class="gn-spinner" role="status" aria-hidden="true"></div><p class="gn-ajax-loading--message">Action en cours, merci de patienter.</span></li>');
        } else { // les autres cas
            this.openModal('gnSubmitFeedbackModal');
        }
    }

    handleSubmitFeedbackStop = (settings) => {
        if ('gnSubmitFeedbackModal' in settings && settings.gnSubmitFeedbackModal) {
            if ($('.gn-ajax-loading').length) {
                $('.gn-ajax-loading').remove();
            } else {
                this.closeModal('gnSubmitFeedbackModal');
            }
        }
    }

    /** Binds resetModalForm on Modal opening */
    customizeModalOpening = () => {
        const modalElements = document.querySelectorAll('dialog.fr-modal');
        modalElements.forEach(element => {
            element.addEventListener('dsfr.disclose', (e) => {
                // prevent closing modal on clicking outside
                e.target.setAttribute('data-fr-concealing-backdrop', 'false');

                this.resetModalForm(e.target);
                this.resetModalFormValidation(e.target);
                this.resetSubmittedModalForm(e.target);
                this.resetTabbedFormValidationStatus();
            });
        });
    }

    /**
     * @description Resets form validation inside a modal identified by its HTML element.
     * @param {Html Element} modalElement
     */
    resetModalFormValidation = (modalElement) => {
        if (modalElement.getElementsByClassName('needs-validation')[0]) {
            for (const elType of ['input', 'select']) {
                for (const inputGroup of modalElement.getElementsByClassName('fr-' + elType + '-group')) {
                    inputGroup.classList.remove('fr-' + elType + '-group--error');
                    inputGroup.classList.remove('fr-' + elType + '-group--valid');
                }
                for (const input of modalElement.getElementsByClassName('fr-' + elType)) {
                    input.classList.remove('fr-' + elType + '--error');
                    input.classList.remove('fr-' + elType + '--valid');
                }
            }

            for (const error of modalElement.getElementsByClassName('fr-error-text')) {
                error.style.display = 'none';
            }
        }
    }

    /**
     * @description Resets "Submitted" state (concealing-backdrop, disabled buttons, spinner / waiting message) on previously submitted modal identified by its HTML element.
     * @param {Html Element} modalElement
     */
    resetSubmittedModalForm = (modalElement) => {
        if (modalElement.getAttribute('data-gn-submitted')) {
            modalElement.querySelectorAll('.fr-btn').forEach(item => {
                if (!item.hasAttribute('data-gn-initial-disabled')) {
                    item.removeAttribute('disabled');
                    item.removeAttribute('data-gn-initial-disabled');
                }
            });
        }
    }

    /**
     * @description Resets form fields value inside a modal identified by its HTML element.
     * @param {Html Element} modalElement
     */
    resetModalForm = (modalElement) => {
        for (const formElement of modalElement.getElementsByTagName('form')) {
            if ('gnPreventFormReset' in formElement.dataset && formElement.dataset.gnPreventFormReset) {
                continue;
            }
            formElement.reset();
        }
    }

    /**
     * add a "show password" toggle button after input[type=password] having the .gnPasswordVisibilityToggle class
     */
    handleVisibilityToggleOnPasswordFields = () => {

        // find the password fields we want to add the functionality to
        const passwordFields = document.querySelectorAll('input[type=password].gnPasswordVisibilityToggle');

        //and leave early if nothing to do
        if (!passwordFields.length) { return; }


        //first create the event handler for toogle button click so we can bind it later (if created after, it would be undefined)
        const togglePassword = (event) => {
            event.preventDefault();
            event.stopPropagation();

            const passwordField = document.getElementById(event.target.dataset.gnTogglePassword);
            const showPassword = event.target.getAttribute('aria-pressed') !== 'true';

            passwordField.setAttribute('type', showPassword ? 'text' : 'password');
            event.target.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
            event.target.title = (showPassword ? 'Cacher' : 'Montrer') + ' le mot de passe';
            event.target.firstChild.classList.remove('fa-eye', 'fa-eye-slash')
            const classToAdd = showPassword ? 'fa-eye-slash' : 'fa-eye';
            event.target.firstChild.classList.add(classToAdd);
        }

        passwordFields.forEach(passwordField => {

            //creation d'un wrapper pour l'input passord et le boutton de toggle
            const passwordWrapper = document.createElement('div');
            passwordWrapper.classList.add('fr-input-wrap', 'fr-input-wrap--addon');
            passwordField.parentNode.insertBefore(passwordWrapper, passwordField);

            // move password field into wrapper
            passwordWrapper.appendChild(passwordField);

            // create visibility toggle button
            const buttonToggler = document.createElement('button');
            buttonToggler.classList.add('fr-btn', 'fr-btn--tertiary');
            buttonToggler.setAttribute('type', 'button');
            buttonToggler.setAttribute('role', 'switch');
            buttonToggler.setAttribute('aria-pressed', 'false');
            buttonToggler.dataset.gnTogglePassword = passwordField.id;
            buttonToggler.title = 'Montrer le mot de passe';
            buttonToggler.id = 'show-passord-for-field-' + passwordField.id
            buttonToggler.addEventListener('click', togglePassword);
            // if form in modal, form is reset on modal open, we need to simulate to reset toogleButton
            passwordField.closest('form').addEventListener('reset', function (e) {
                buttonToggler.setAttribute('aria-pressed', 'true');
                buttonToggler.click();
            })

            // adding fontawesome icon inside toggle button
            const buttonTogglerContent = document.createElement('i');
            buttonTogglerContent.classList.add('fas', 'fa-eye');
            buttonTogglerContent.style = 'pointer-events: none;'; // important so that click on the icon still fires button click
            buttonToggler.appendChild(buttonTogglerContent);

            //put the toggle button after passwordField
            passwordField.after(buttonToggler)
        });
    };

    /**
     * @description Display a modal view identified by its HTML id.
     * @param {String} idModal Modal bloc HTML id.
     */
    openModal = (idModal) => {
        const modalElement = document.getElementById(idModal);
        if (modalElement && modalElement.classList.contains('fr-modal') && window.dsfr(modalElement) && ('modal' in window.dsfr(modalElement))) {
            window.dsfr(modalElement).modal.disclose();
        }
    }

    /**
     * @description Close a modal view identified by its HTML id.
     * @param {String} idModal Modal bloc HTML id.
     * @see #openModal
     */
    closeModal = (idModal) => {
        const modalElement = document.getElementById(idModal);
        if (modalElement && modalElement.classList.contains('fr-modal') && window.dsfr(modalElement) && ('modal' in window.dsfr(modalElement))) {
            window.dsfr(modalElement).modal.conceal();
        }
    }

    addMessageTemplateToDom = () => {

        let messageTemplateContainer = document.createElement('template');
        messageTemplateContainer.id = "message-template";

        const messageTemplate = '<div class="gn-flash-message">' +
            '<div class="fr-alert" role="alert">' +
            '<p class="fr-alert__title"></p>' +
            '<button type="button" class="fr-btn--close fr-btn" title="Masquer le message">Masquer le message</button>' +
            '</div>' +
            '</div>';
        messageTemplateContainer.innerHTML = messageTemplate;
        document.body.appendChild(messageTemplateContainer)

    }

    hideMessages = () => {
        const messages = document.querySelectorAll('#message-area .gn-flash-message');
        messages.forEach(message => message.remove());
    }

    bindFlashMessageDismiss = () => {
        const messageArea = document.querySelector('#message-area');
        if (!messageArea) {
            return;
        }

        messageArea.addEventListener('click', (event) => {
            const closeButton = event.target.closest('.gn-flash-message .fr-btn--close');
            if (!closeButton || !messageArea.contains(closeButton)) {
                return;
            }

            event.preventDefault();
            this.dismissFlashMessage(closeButton.closest('.gn-flash-message'));
        });
    }

    dismissFlashMessage = (message) => {
        if (!(message instanceof HTMLElement) || message.classList.contains('is-closing')) {
            return;
        }

        const removeMessage = () => {
            if (message.isConnected) {
                message.remove();
            }
        };

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            removeMessage();
            return;
        }

        message.classList.add('is-closing');
        message.addEventListener('transitionend', (event) => {
            if (event.target === message && event.propertyName === 'opacity') {
                removeMessage();
            }
        });
        window.setTimeout(removeMessage, 400);
    }

    /**
     * @description Display an information message with a DSFR Alert composern with specific level color.
     * @param {string} level Alert level, possible value : info, success, warning, error
     * @param {string} message The message to display.
     */
    displayMessage = (level, message) => {
        const messageArea = document.querySelector('#message-area');
        const divUniqueId = 'fr-alert-' + level + '-' + this.generateHtmlRandomId();
        const levelLabel = this.getLevelLabel(level);
        const messageTemplateContainer = document.querySelector("#message-template");
        const messageTemplate = document.importNode(messageTemplateContainer.content, true).firstChild;
        messageTemplate.setAttribute('id', divUniqueId);
        messageTemplate.querySelector('.fr-alert').classList.add('fr-alert--' + level);
        messageTemplate.querySelector('.fr-alert p.fr-alert__title').innerHTML = levelLabel + message;
        messageArea.prepend(messageTemplate);
    }

    /**
     * Generate a 7 chars pseudo random (non-crypto) string composed of letters and numbers.
     *
     * @returns {string} usually used to produce a unique id for HTML elements.
     */
    generateHtmlRandomId = () => {
        return Math.random().toString(36).substring(2, 9);
    }

    /**
     * Return the label for a given alert message level.
     *
     * @param {string} level should be one of info, success, warning or error
     * @returns {string} a human friendly formatted flavour of level
     */
    getLevelLabel = (level) => {
        let levelLabel = '';
        switch (level) {
            case 'info':
            case 'success':
                levelLabel = 'Information : ';
                break;
            case 'warning':
                levelLabel = 'Attention : ';
                break;
            case 'error':
                levelLabel = 'Erreur : ';
                break;
        }
        return levelLabel;
    }

    /**
     * Ask DSFR to recompute --tabs-height from the active panel.
     * @see https://github.com/GouvernementFR/dsfr/issues/936
     */
    resizeDsfrTabs = (fromNode) => {
        const tabsRoot = fromNode?.closest?.('.fr-tabs') || document.querySelector('.fr-tabs');
        const tabsList = tabsRoot?.querySelector('.fr-tabs__list');
        const selected = tabsRoot?.querySelector('.fr-tabs__panel--selected');
        if (!tabsRoot || !selected) {
            return;
        }

        const apply = () => {
            try {
                if (tabsList && typeof window.dsfr === 'function') {
                    window.dsfr(tabsList).tabsList?.resize?.();
                }
            } catch (_) {
                // DSFR may not be ready yet on first paint
            }

            // Fallback when resize() no-ops: mirror DSFR's own formula.
            const panelHeight = Math.round(selected.offsetHeight);
            const listHeight = tabsList ? Math.round(tabsList.offsetHeight) : 0;
            if (panelHeight > 0) {
                tabsRoot.style.setProperty('--tabs-height', (panelHeight + listHeight - 4) + 'px');
            }
        };

        requestAnimationFrame(() => requestAnimationFrame(apply));
        setTimeout(apply, 50);
        setTimeout(apply, 200);
    }

    /**
     * Destroy bootstrap-table instances in sibling tab panels.
     * Firefox + DSFR: two live bootstrap-tables in the same .fr-tabs blank the page
     * when switching (huge --tabs-height / overflow:hidden).
     */
    destroyBootstrapTablesInOtherTabPanels = (activePanel) => {
        const tabsRoot = activePanel?.closest?.('.fr-tabs');
        if (!tabsRoot || typeof $.fn?.bootstrapTable === 'undefined') {
            return;
        }

        tabsRoot.querySelectorAll('.fr-tabs__panel').forEach((panel) => {
            if (panel === activePanel) {
                return;
            }
            panel.querySelectorAll('table').forEach((table) => {
                const $table = $(table);
                if (!$table.data('bootstrap.table')) {
                    return;
                }
                $table.bootstrapTable('destroy');
                table.dataset.gnTableInited = 'false';
            });
        });
    }

    /**
     * Init bootstrap-table only once the panel has a real width.
     */
    initBootstrapTableWhenPanelReady = (table, panel) => {
        if (typeof $.fn?.bootstrapTable === 'undefined') {
            return;
        }
        if ($(table).data('bootstrap.table')) {
            table.dataset.gnTableInited = 'true';
            this.resizeDsfrTabs(panel);
            return;
        }

        const tryInit = (attempts = 0) => {
            if (panel.offsetWidth < 2 && attempts < 60) {
                requestAnimationFrame(() => tryInit(attempts + 1));
                return;
            }

            try {
                this.destroyBootstrapTablesInOtherTabPanels(panel);

                if ($(table).data('bootstrap.table')) {
                    $(table).bootstrapTable('destroy');
                }

                $(table).bootstrapTable();
                table.dataset.gnTableInited = 'true';
                $(table).off('post-body.bs.table.gnTabs load-success.bs.table.gnTabs');
                $(table).on('post-body.bs.table.gnTabs load-success.bs.table.gnTabs', () => this.resizeDsfrTabs(panel));
                this.resizeDsfrTabs(panel);
            } catch (err) {
                console.error('GN.initBootstrapTableWhenPanelReady', err);
                table.dataset.gnTableInited = 'false';
            }
        };

        tryInit(0);
    }

    /**
     * Strip data-toggle from tab panels before bootstrap-table data-api runs.
     * Safe to call before the plugin is loaded.
     */
    stripBootstrapTableDataToggleInTabPanels = () => {
        document.querySelectorAll('.fr-tabs__panel table[data-toggle="table"]').forEach((table) => {
            const panel = table.closest('.fr-tabs__panel');
            if (!panel || panel.closest('dialog')) {
                return;
            }

            table.removeAttribute('data-toggle');
            table.dataset.gnDeferredTable = 'true';
        });
    }

    /**
     * Only one bootstrap-table live per .fr-tabs: init the selected panel, defer
     * the others, destroy siblings on disclose.
     */
    deferBootstrapTableInHiddenTabPanels = () => {
        this.stripBootstrapTableDataToggleInTabPanels();

        if (typeof $.fn?.bootstrapTable === 'undefined') {
            return;
        }

        // Defaults (incl. gn-table classes for colored action buttons) must apply before init.
        this.customizeBootstrapTableDefaults();

        document.querySelectorAll('.fr-tabs__panel').forEach((panel) => {
            if (panel.closest('dialog') || panel.dataset.gnTabsTableBound === 'true') {
                return;
            }
            panel.dataset.gnTabsTableBound = 'true';

            panel.addEventListener('dsfr.disclose', () => {
                panel.querySelectorAll('table[data-gn-deferred-table]').forEach((table) => {
                    this.initBootstrapTableWhenPanelReady(table, panel);
                });
                this.resizeDsfrTabs(panel);
            });

            if (panel.classList.contains('fr-tabs__panel--selected')) {
                panel.querySelectorAll('table[data-gn-deferred-table]').forEach((table) => {
                    this.initBootstrapTableWhenPanelReady(table, panel);
                });
            }
        });
    }

    /**
     * Apply usefull defaults for GN
     */
    customizeBootstrapTableDefaults = () => {
        if (typeof $.fn?.bootstrapTable?.defaults === 'undefined') {
            //if bootstraptable not loaded, get out
            return;
        }
        if (this._bootstrapTableDefaultsApplied) {
            return;
        }
        this._bootstrapTableDefaultsApplied = true;

        $.extend($.fn.bootstrapTable.defaults, {
            buttonsPrefix: 'fr-btn', // for DSFR , .fr-btn replaces bootstrap .btn
            classes: 'gn-table table table-sm table-bordered table-hover table-striped',
            iconSize: 'sm',
            locale: 'fr-FR',
            pagination: true,
            showExtendedPagination: true,
            pageSize: 25,
            pageList: [25, 50, 100, 'all'],
            search: true,
            // Do NOT set height: 'auto': any truthy height enables fixed-height mode.
            // With height:'auto', resetView does ('auto' - toolbar) => NaN, Firefox then
            // measures the header clone at width:1px, cells wrap char-by-char to ~140kpx,
            // and DSFR locks .fr-tabs { height: var(--tabs-height); overflow: hidden }.
            paginationVAlign: 'both'
        });
        delete $.fn.bootstrapTable.defaults.height;

        // unfortunately, small button in DSFR are set with a .fr-btn--sm and not .fr-btn-sm
        // so replace it after bootstrap-table is rendered.
        const gnTables = document.querySelectorAll('table');
        gnTables.forEach(gnTable => {
            $(gnTable).on('post-body.bs.table', (e, name, args) => {
                const root = gnTable.closest('.bootstrap-table') || gnTable;
                root.querySelectorAll('.fr-btn-sm').forEach((elem) => {
                    elem.classList.replace('fr-btn-sm', 'fr-btn--sm');
                });
                // Block wrapper so container queries can measure action-cell width
                // (container-type is ignored on table-cell).
                root.querySelectorAll('.gn-actions').forEach((actions) => {
                    if (actions.parentElement?.classList.contains('gn-actions-host')) {
                        return;
                    }
                    const host = document.createElement('div');
                    host.className = 'gn-actions-host';
                    actions.parentNode.insertBefore(host, actions);
                    host.appendChild(actions);
                });
            })

            $(gnTable).on('post-header.bs.table', (e, name, args) => {
                const tableContainer = gnTable.closest('.fixed-table-container');
                if (tableContainer) {
                    tableContainer.style.paddingBottom = '1em';
                    tableContainer.style.borderBottom = 'none';
                }
            })
        })
    }
    /**
     * add a gn-label--mandatory class on required fields' labels
     */
    handleRequiredVisibilityOnLabels = () => {
        document.querySelectorAll('[required]:not([type=radio])').forEach(elem => {
            document.querySelector('label[for=' + elem.getAttribute('id') + ']')?.classList.add('gn-label--mandatory');
        })
    }

    displayTabbedFormValidationStatus = (formElement) => {

        this.resetTabbedFormValidationStatus();

        const parentDialog = formElement.closest('dialog');
        const tabPanels = formElement.querySelectorAll('.fr-tabs__panel');
        let hasError = false;

        tabPanels.forEach((tabPanel) => {
            const tabId = tabPanel.getAttribute('aria-labelledby')
            const errors = tabPanel.querySelectorAll('.fr-input--error, .fr-select--error, .fr-fieldset--error');

            if (errors.length) {
                hasError = true;
                document.getElementById(tabId)?.classList.add('gn-tabs__tab--error', 'fr-tabs__tab--icon-left', 'fr-icon-error-fill');
            }
        });

        if (parentDialog && hasError) {
            parentDialog.querySelector('.fr-modal__header').scrollIntoView({ behavior: "smooth" });
        }
    }

    resetTabbedFormValidationStatus = () => {
        document.querySelectorAll('.gn-tabs__tab--error').forEach((tabButton) => {
            tabButton.classList.remove('gn-tabs__tab--error', 'fr-tabs__tab--icon-left', 'fr-icon-error-fill');
            // the evaluation of  "tabButton.offsetWidth" is needed to re-run css animation
            // this just a way to evalutate the expression without using void(), which is raised as a critial code smell by  sonarqube
            tabButton.setAttribute('offsetWidthVoid', tabButton.offsetWidth);
        });
    }

    /** init a tooltip on copy button, and handle input source text copy with Clipboard API */
    handleCopyToClipboardButton = () => {

        const copyButtonSelector = '.copy-btn';
        const sourceCopySelector = '.input-btn';
        const copyInClipboardText = 'Copier dans le presse-papier';
        const copiedInClipboardText = 'Copié !';
        const copyManualyText = 'Copier avec Ctrl+C';

        const buttons = document.querySelectorAll(copyButtonSelector);

        buttons.forEach((button) => {
            const container = button.closest('dialog') || document.body;

            $(button).tooltip({
                container: container,
                trigger: 'hover',
                placement: 'top'
            });

            if (container.tagName === 'DIALOG') {
                container.addEventListener('dsfr.disclose', (e) => {
                    button.setAttribute('data-original-title', copyInClipboardText);
                });
            }

            button.addEventListener('copied', function (event, message) {
                $(this).tooltip('hide').attr('data-original-title', event.detail).tooltip('show');
            });

            button.addEventListener('click', function () {
                const sourceInput = button.parentElement.querySelector(sourceCopySelector);
                sourceInput.select();

                navigator.clipboard.writeText(sourceInput.value).then(() => {
                    // Clipboard successfully set*
                    this.dispatchEvent(new CustomEvent('copied', { detail: copiedInClipboardText }));
                }, () => {
                    // Clipboard write failed
                    this.dispatchEvent(new CustomEvent('copied', { detail: copyManualyText }));
                }).catch(err => {
                    this.dispatchEvent(new CustomEvent('copied', { detail: copyManualyText }));
                });
            });
        });
    }

    /**
     * To fix a behaviour break in modal disclose since DSFR 1.10.0
     *
     * Modal now need a button with attributes data-fr-opened="false" aria-controls="modal-id" to be opened, even with
     * the javascript API.
     *
     * This fixed function checks for every dialog in page if an opening button exists.
     * If not, a hidden button with correct attributes is added into the DOM (just before the dialog)
     * @see https://github.com/GouvernementFR/dsfr/issues/728
     */
    fixDsfrModalDiscloseWithoutProperButton = () => {
        const dialogs = document.querySelectorAll("dialog");
        dialogs.forEach((dialog, i) => {
            const hasbutton = document.querySelectorAll(
                "[aria-controls=" + dialog.id + "][data-fr-opened]"
            );
            if (!hasbutton.length) {
                const missingButton = document.createElement("button");
                missingButton.hidden = "hidden";
                missingButton.setAttribute("aria-controls", dialog.id);
                missingButton.setAttribute("data-fr-opened", "false");
                dialog.parentNode.insertBefore(missingButton, dialog);
                /* console.log('inserted a button of dialog ' + dialog.id); */

            }
        });
    }
}

window.GN = new GirNum();
