/*!
 * SPDX-FileCopyrightText: 2023 Syndicat mixte Gironde Numérique
 *
 * SPDX-License-Identifier: Apache-2.0
 */

$(document).ready(function () {
    // GN is an instance of GirNum class instancied at the end of girnum.js in the global scope

    /**
     * To fix left and right key navigation inside input and textarea.
     * Because it is trapped by dsfr tab component on .fr-tabs container
     * @see https://gouvfr.atlassian.net/servicedesk/customer/portal/1/DSFR-741
     * @see https://github.com/GouvernementFR/dsfr/issues/392 for textarea (should be fixed in dsfr-1.9.0)
     * @see https://github.com/GouvernementFR/dsfr/issues/517 for input (should be fixed in dsfr-1.10.0)
     *
     */
    GN.fixDsfrInputNavigationInTabComponents();

    /**
     * To fix modal behaviour since DSFR 1.6.0, where <dialog> inside tab-panel are displayed inside tab-panel and not screen wide.
     * @see https://gouvfr.atlassian.net/servicedesk/customer/portal/1/DSFR-820
     * fixed in DSFR-1.8.0 - fix(tabs): Ouverture de modal à l'intérieur d'un composant onglet [DS-2731] (#405)
     * @see https://github.com/GouvernementFR/dsfr/pull/405
     *
     * Réactivation du fix suite à un pb de scroll de la modale lors de l'interraction avec un formulaire.
     * @see https://gitlab.girondenumerique.fr/girnumservice/gemel/-/issues/80
     *
     * En attente du fix DSFR
     * @see https://github.com/GouvernementFR/dsfr/issues/614
    */
    GN.fixDsfrModalInTabComponents();

    /**
     * To fix a behaviour break in modal disclose since DSFR 1.10.0
     *
     * Modal now need a button with attributes data-fr-opened="false" aria-controls="modal-id" to be opened, even with
     * the javascript API.
     * @see https://github.com/GouvernementFR/dsfr/issues/728
     */
    GN.fixDsfrModalDiscloseWithoutProperButton();

    /* Calculate most appropriate navLink to set it aria-current in main nav*/
    GN.setCurrentMainNavLink();

    /* Prevent non "primary button" to submit form */
    GN.preventNonPrimaryButtonToSubmitForm();

    /** Permet le re-focus d'onglet actif au rechargement avec l'api dsfr */
    GN.handleActiveTabFocusOnReload();

    /** Gère la validation des formulaire et la soumission des formulaires .ajax-form */
    GN.handleFormValidationControl();

    /** ajout un bouton de toggle password visibility sur les input de type password qui on la classe .gnPasswordVisibilityToggle */
    GN.handleVisibilityToggleOnPasswordFields();

    /** permet de configurer le comportement à l'ouverture d'une modale (empeche le click en-dehors, resetForm, ...) */
    GN.customizeModalOpening();

    /** permet de configurer certaines valeurs par défaut de bootstrap-table */
    GN.customizeBootstrapTableDefaults();

    /** One live bootstrap-table per DSFR tabs; init selected, destroy siblings on switch */
    GN.deferBootstrapTableInHiddenTabPanels();

    /** Ajoute l'indicatif obligatoire sur les champs requis */
    GN.handleRequiredVisibilityOnLabels();

    /** fait fonctionner le tooltip et le copyToClipboard sur les boutons copier */
    GN.handleCopyToClipboardButton();
});
