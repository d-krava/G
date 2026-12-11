/**
 * Validateur de mots de passe paramétrable et réutilisable
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class PasswordValidator {
    /**
     * @param {Object} config Configuration du validateur
     * @param {string} config.passwordFieldId ID du champ mot de passe
     * @param {string} config.confirmFieldId ID du champ de confirmation
     * @param {string} config.strengthIndicatorId ID de l'indicateur de force
     * @param {string} config.confirmIndicatorId ID de l'indicateur de confirmation
     * @param {string} config.submitButtonSelector Sélecteur du bouton de soumission
     * @param {Object} config.rules Règles de validation personnalisées
     * @param {Object} config.messages Messages personnalisés
     */
    constructor(config = {}) {
        const minLengthFromSettings = Number(window?.gnSettings?.passwordPolicy?.minLength ?? 8);
        const minLength = Number.isInteger(minLengthFromSettings) && minLengthFromSettings > 0 ? minLengthFromSettings : 8;

        // Configuration par défaut
        this.config = {
            passwordFieldId: 'new-password',
            confirmFieldId: 'new-password_confirm',
            strengthIndicatorId: 'password-strength',
            confirmIndicatorId: 'password-confirm-status',
            submitButtonSelector: 'button[type="submit"]',
            rules: {
                minLength,
                requireUppercase: true,
                requireLowercase: true,
                requireNumbers: true,
                requireSpecialChars: false,
                minTypes: 3
            },
            colors: {
                valid: '#1f8d49',
                invalid: '#ce0500'
            },
            messages: {
                strength: {
                    veryWeak: 'Très faible',
                    weak: 'Faible',
                    medium: 'Moyenne',
                    strong: 'Forte',
                    veryStrong: 'Très forte'
                },
                criteria: {
                    length: `${minLength} caractères minimum`,
                    uppercase: 'Au moins une majuscule',
                    lowercase: 'Au moins une minuscule',
                    numbers: 'Au moins un chiffre',
                    specialChars: 'Au moins un caractère spécial'
                },
                confirm: {
                    match: 'Les mots de passe correspondent',
                    noMatch: 'Les mots de passe ne correspondent pas'
                }
            },
            ...config
        };

        this.init();
    }

    init() {
        this.elements = this.getElements();
        this.bindEvents();
        this.initialValidation();
    }

    /**
     * Récupère les éléments DOM nécessaires
     */
    getElements() {
        const elements = {};

        // Champ mot de passe
        elements.passwordField = document.getElementById(this.config.passwordFieldId);
        if (!elements.passwordField) {
            console.warn(`PasswordValidator: Champ mot de passe '${this.config.passwordFieldId}' non trouvé`);
            return null;
        }

        // Champ de confirmation (optionnel)
        elements.confirmField = document.getElementById(this.config.confirmFieldId);

        // Indicateurs (optionnels)
        elements.strengthIndicator = document.getElementById(this.config.strengthIndicatorId);
        elements.confirmIndicator = document.getElementById(this.config.confirmIndicatorId);

        // Bouton de soumission
        elements.submitButton = document.querySelector(this.config.submitButtonSelector);

        return elements;
    }

    /**
     * Lie les événements aux champs
     */
    bindEvents() {
        if (!this.elements) return;

        // Validation de la force du mot de passe en temps réel
        this.elements.passwordField.addEventListener('input', () => {
            this.validatePasswordStrength();
            this.updateFormValidation();
        });

        // Vérification de la confirmation en temps réel
        if (this.elements.confirmField) {
            this.elements.confirmField.addEventListener('input', () => {
                this.validatePasswordConfirmation();
                this.updateFormValidation();
            });
        }
    }

    /**
     * Validation initiale
     */
    initialValidation() {
        if (this.elements.passwordField.value) {
            this.validatePasswordStrength();
        }
        if (this.elements.confirmField && this.elements.confirmField.value) {
            this.validatePasswordConfirmation();
        }
    }

    /**
     * Valide la force du mot de passe selon les règles configurées
     */
    validatePasswordStrength() {
        const password = this.elements.passwordField.value;
        const result = this.checkPasswordStrength(password);

        if (this.elements.strengthIndicator) {
            this.updateStrengthIndicator(result);
        }

        return result.isValid;
    }

    /**
     * Vérifie la force du mot de passe selon les règles
     */
    checkPasswordStrength(password) {
        const checks = {};
        const rules = this.config.rules;

        // Vérifications de base
        checks.length = password.length >= rules.minLength;

        if (rules.requireUppercase) {
            checks.uppercase = /[A-Z]/.test(password);
        }
        if (rules.requireLowercase) {
            checks.lowercase = /[a-z]/.test(password);
        }
        if (rules.requireNumbers) {
            checks.numbers = /[0-9]/.test(password);
        }
        if (rules.requireSpecialChars) {
            checks.specialChars = /[@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/.test(password);
        }

        // Calcul du score
        const score = Object.values(checks).filter(Boolean).length;
        const isValid = score >= rules.minTypes && checks.length;

        return {
            isValid,
            score,
            checks,
            password,
            totalChecks: Object.keys(checks).length
        };
    }

    /**
     * Met à jour l'indicateur visuel de force
     */
    updateStrengthIndicator(result) {
        if (!this.elements.strengthIndicator) return;

        const { score, checks, totalChecks } = result;

        // Nettoyer les classes existantes
        this.elements.strengthIndicator.className = 'fr-callout fr-mb-2w';

        // Ajouter la classe de couleur appropriée
        if (score === totalChecks) {
            this.elements.strengthIndicator.classList.add('fr-callout--success');
        } else if (score >= this.config.rules.minTypes) {
            this.elements.strengthIndicator.classList.add('fr-callout--info');
        } else if (score >= 2) {
            this.elements.strengthIndicator.classList.add('fr-callout--warning');
        } else {
            this.elements.strengthIndicator.classList.add('fr-callout--error');
        }

        this.elements.strengthIndicator.innerHTML = this.generateStrengthHTML(result);
    }

    /**
     * Génère le HTML pour l'indicateur de force
     */
    generateStrengthHTML(result) {
        const { score, checks, totalChecks } = result;
        const strengthText = this.getStrengthText(score, totalChecks);
        const checksHTML = this.generateChecksHTML(checks);

        return `
            <p class="fr-callout__text">
                <strong>Force du mot de passe : ${strengthText}</strong>
            </p>
            <div class="fr-callout__text">
                <p class="fr-text--sm fr-mb-1w">Critères respectés :</p>
                <ul class="fr-text--sm">
                    ${checksHTML}
                </ul>
            </div>
        `;
    }

    /**
     * Retourne le texte de force
     */
    getStrengthText(score, totalChecks) {
        const percentage = (score / totalChecks) * 100;

        if (percentage === 100) return this.config.messages.strength.veryStrong;
        if (percentage >= 80) return this.config.messages.strength.strong;
        if (percentage >= 60) return this.config.messages.strength.medium;
        if (percentage >= 40) return this.config.messages.strength.weak;
        return this.config.messages.strength.veryWeak;
    }

    /**
     * Génère le HTML pour les critères
     */
    generateChecksHTML(checks) {
        const criteriaMap = {
            length: this.config.messages.criteria.length,
            uppercase: this.config.messages.criteria.uppercase,
            lowercase: this.config.messages.criteria.lowercase,
            numbers: this.config.messages.criteria.numbers,
            specialChars: this.config.messages.criteria.specialChars
        };

        return Object.entries(checks).map(([key, isMet]) => {
            const label = criteriaMap[key];
            if (!label) return '';

            const icon = isMet ? 'fr-icon-check-line' : 'fr-icon-close-line';
            const color = isMet ? this.config.colors.valid : this.config.colors.invalid;

            return `
                <li style="list-style: none; color: ${color};">
                    <span class="fr-icon ${icon}" aria-hidden="true"></span>
                    ${label}
                </li>
            `;
        }).join('');
    }

    /**
     * Valide la confirmation du mot de passe
     */
    validatePasswordConfirmation() {
        if (!this.elements.confirmField) return true;

        const password = this.elements.passwordField.value;
        const confirm = this.elements.confirmField.value;

        const isValid = password === confirm && password.length > 0;

        if (this.elements.confirmIndicator) {
            this.updateConfirmIndicator(isValid);
        }

        return isValid;
    }

    /**
     * Met à jour l'indicateur de confirmation
     */
    updateConfirmIndicator(isValid) {
        if (!this.elements.confirmIndicator) return;

        if (this.elements.confirmField.value.length === 0) {
            this.elements.confirmIndicator.innerHTML = '';
            this.elements.confirmIndicator.className = '';
            return;
        }

        if (isValid) {
            this.elements.confirmIndicator.innerHTML = `
                <span class="fr-icon fr-icon-check-line fr-text--success" aria-hidden="true"></span>
                ${this.config.messages.confirm.match}
            `;
            this.elements.confirmIndicator.className = 'fr-text--success fr-mt-1w';
            this.elements.confirmIndicator.style = 'color: ' + this.config.colors.valid + ';';
        } else {
            this.elements.confirmIndicator.innerHTML = `
                <span class="fr-icon fr-icon-close-line fr-text--error" aria-hidden="true"></span>
                ${this.config.messages.confirm.noMatch}
            `;
            this.elements.confirmIndicator.className = 'fr-text--error fr-mt-1w';
            this.elements.confirmIndicator.style = 'color: ' + this.config.colors.invalid + ';';
        }
    }

    /**
     * Met à jour la validation du formulaire
     */
    updateFormValidation() {
        if (!this.elements.submitButton) return;

        const passwordValid = this.validatePasswordStrength();
        const confirmValid = this.elements.confirmField ? this.validatePasswordConfirmation() : true;

        this.elements.submitButton.disabled = !(passwordValid && confirmValid);
    }

    /**
     * Méthode publique pour vérifier si le formulaire est valide
     */
    isValid() {
        const passwordValid = this.validatePasswordStrength();
        const confirmValid = this.elements.confirmField ? this.validatePasswordConfirmation() : true;
        return passwordValid && confirmValid;
    }

    /**
     * Méthode publique pour réinitialiser la validation
     */
    reset() {
        if (this.elements.strengthIndicator) {
            this.elements.strengthIndicator.innerHTML = '';
            this.elements.strengthIndicator.className = '';
        }
        if (this.elements.confirmIndicator) {
            this.elements.confirmIndicator.innerHTML = '';
            this.elements.confirmIndicator.className = '';
        }
        this.updateFormValidation();
    }
}

// Initialisation automatique avec configuration par défaut
document.addEventListener('DOMContentLoaded', () => {
    // Recherche automatique des formulaires de mot de passe
    const passwordFields = document.querySelectorAll('input[type="password"][id*="password"]');

    passwordFields.forEach(field => {
        const fieldId = field.id;

        // Configuration automatique basée sur l'ID du champ
        if (fieldId === 'password') {
            new PasswordValidator({
                passwordFieldId: 'password',
                confirmFieldId: 'password_confirm',
                strengthIndicatorId: 'password-strength',
                confirmIndicatorId: 'password-confirm-status'
            });
        }
        // Ajouter d'autres configurations automatiques si nécessaire
    });
});
