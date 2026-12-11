/**
 * Configurations prédéfinies pour le validateur de mots de passe
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

/**
 * Configuration par défaut (règles actuelles de l'application)
 * - 8 caractères minimum
 * - 3 types sur 4 (majuscules, minuscules, chiffres)
 */
const DEFAULT_CONFIG = {
    rules: {
        minLength: 8,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: false,
        minTypes: 3
    },
    messages: {
        criteria: {
            length: '8 caractères minimum',
            uppercase: 'Au moins une majuscule',
            lowercase: 'Au moins une minuscule',
            numbers: 'Au moins un chiffre'
        }
    }
};

/**
 * Configuration stricte (recommandations NIST/OWASP)
 * - 12 caractères minimum
 * - 4 types sur 5 (majuscules, minuscules, chiffres, caractères spéciaux)
 */
const STRICT_CONFIG = {
    rules: {
        minLength: 12,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: true,
        minTypes: 4
    },
    messages: {
        criteria: {
            length: '12 caractères minimum',
            uppercase: 'Au moins une majuscule',
            lowercase: 'Au moins une minuscule',
            numbers: 'Au moins un chiffre',
            specialChars: 'Au moins un caractère spécial'
        }
    }
};

/**
 * Configuration intermédiaire (compromis sécurité/usage)
 * - 10 caractères minimum
 * - 3 types sur 4 (majuscules, minuscules, chiffres)
 */
const INTERMEDIATE_CONFIG = {
    rules: {
        minLength: 10,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: false,
        minTypes: 3
    },
    messages: {
        criteria: {
            length: '10 caractères minimum',
            uppercase: 'Au moins une majuscule',
            lowercase: 'Au moins une minuscule',
            numbers: 'Au moins un chiffre'
        }
    }
};

/**
 * Configuration simple (connexion basique)
 * - 6 caractères minimum
 * - 1 type sur 3 (majuscules, minuscules, chiffres)
 */
const SIMPLE_CONFIG = {
    rules: {
        minLength: 6,
        requireUppercase: false,
        requireLowercase: true,
        requireNumbers: false,
        requireSpecialChars: false,
        minTypes: 1
    },
    messages: {
        criteria: {
            length: '6 caractères minimum',
            lowercase: 'Au moins une minuscule'
        }
    }
};

/**
 * Configuration pour administrateurs (sécurité maximale)
 * - 16 caractères minimum
 * - 5 types sur 5 (tous les types requis)
 */
const ADMIN_CONFIG = {
    rules: {
        minLength: 16,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: true,
        minTypes: 5
    },
    messages: {
        criteria: {
            length: '16 caractères minimum',
            uppercase: 'Au moins une majuscule',
            lowercase: 'Au moins une minuscule',
            numbers: 'Au moins un chiffre',
            specialChars: 'Au moins un caractère spécial'
        }
    }
};

/**
 * Exemple d'utilisation avec configuration personnalisée
 */
const CUSTOM_CONFIG_EXAMPLE = {
    passwordFieldId: 'custom-password',
    confirmFieldId: 'custom-password-confirm',
    strengthIndicatorId: 'custom-password-strength',
    confirmIndicatorId: 'custom-password-confirm-status',
    rules: {
        minLength: 14,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: true,
        minTypes: 4
    },
    messages: {
        strength: {
            veryWeak: 'Très faible',
            weak: 'Faible',
            medium: 'Moyenne',
            strong: 'Forte',
            veryStrong: 'Excellente'
        },
        criteria: {
            length: '14 caractères minimum',
            uppercase: 'Au moins une majuscule',
            lowercase: 'Au moins une minuscule',
            numbers: 'Au moins un chiffre',
            specialChars: 'Au moins un caractère spécial'
        }
    }
};

// Export des configurations (si supporté)
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        DEFAULT_CONFIG,
        STRICT_CONFIG,
        INTERMEDIATE_CONFIG,
        SIMPLE_CONFIG,
        ADMIN_CONFIG,
        CUSTOM_CONFIG_EXAMPLE
    };
}

// Export global pour utilisation dans le navigateur
if (typeof window !== 'undefined') {
    window.PasswordConfigs = {
        DEFAULT_CONFIG,
        STRICT_CONFIG,
        INTERMEDIATE_CONFIG,
        SIMPLE_CONFIG,
        ADMIN_CONFIG,
        CUSTOM_CONFIG_EXAMPLE
    };
}
