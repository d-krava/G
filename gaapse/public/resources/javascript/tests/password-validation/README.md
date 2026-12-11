# Validateur de mots de passe JavaScript

## 📁 Fichiers

- `password-validation.js` - Classe principale de validation des mots de passe

## 🚀 Utilisation

### 1. Configuration par défaut (pour votre formulaire de réinitialisation)

Le validateur s'initialise automatiquement pour les formulaires avec les IDs suivants :
- `password` - Champ mot de passe
- `password_confirm` - Champ de confirmation
- `password-strength` - Indicateur de force
- `password-confirm-status` - Indicateur de confirmation

### 2. Configuration personnalisée

```javascript
// Pour un autre formulaire avec des règles différentes
new PasswordValidator({
    passwordFieldId: 'autre-password',
    confirmFieldId: 'autre-password-confirm',
    strengthIndicatorId: 'autre-password-strength',
    rules: {
        minLength: 10,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSpecialChars: true,
        minTypes: 4
    }
});
```

### 3. Règles de validation configurables

- `minLength` : Longueur minimale (défaut: 8)
- `requireUppercase` : Requiert des majuscules (défaut: true)
- `requireLowercase` : Requiert des minuscules (défaut: true)
- `requireNumbers` : Requiert des chiffres (défaut: true)
- `requireSpecialChars` : Requiert des caractères spéciaux (défaut: false)
- `minTypes` : Nombre minimum de types requis (défaut: 3)

## 🎨 Intégration dans les templates

### Template HTML requis

```html
<!-- Indicateur de force du mot de passe -->
<div id="password-strength" class="fr-callout fr-mb-2w">
    <!-- Contenu initial -->
</div>

<!-- Champ mot de passe -->
<input type="password" id="password" name="password" />

<!-- Champ de confirmation -->
<input type="password" id="password_confirm" name="password_confirm" />

<!-- Indicateur de statut de confirmation -->
<div id="password-confirm-status"></div>

<!-- Bouton de soumission -->
<button type="submit" disabled>Envoyer</button>
```

### Inclusion du script

```html
{% block script %}
    <script src="/resources/javascript/password-validation.js"></script>
{% endblock %}
```

## ✨ Fonctionnalités

- ✅ **Validation en temps réel** à chaque frappe
- ✅ **Indicateur visuel** de force avec couleurs
- ✅ **Vérification de confirmation** en temps réel
- ✅ **Désactivation du bouton** si invalide
- ✅ **Design system de l'État** (DSFR)
- ✅ **Configuration flexible** et réutilisable
- ✅ **Gestion d'erreurs** robuste

## 🔧 Personnalisation des messages

```javascript
new PasswordValidator({
    messages: {
        strength: {
            veryWeak: 'Très faible',
            weak: 'Faible',
            medium: 'Moyenne',
            strong: 'Forte',
            veryStrong: 'Excellente'
        },
        criteria: {
            length: '10 caractères minimum',
            uppercase: 'Au moins une majuscule',
            // ... autres critères
        }
    }
});
```

## 📱 Compatibilité

- ✅ Tous les navigateurs modernes
- ✅ Support ES6+
- ✅ Compatible avec le design system de l'État
- ✅ Responsive design

## 🚨 Dépannage

### Le validateur ne se lance pas
- Vérifiez que le fichier JavaScript est bien chargé
- Vérifiez que les IDs correspondent dans le HTML
- Consultez la console du navigateur pour les erreurs

### Les indicateurs ne s'affichent pas
- Vérifiez que les éléments HTML ont les bons IDs
- Vérifiez que les classes CSS DSFR sont bien chargées

### Validation trop stricte
- Ajustez les règles dans la configuration
- Modifiez le paramètre `minTypes` si nécessaire


