<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Enum;

enum Action: string {
    /**
     * ADDUSER.
     */
    case ADDUSER = 'Ajout utilisateur';
    /**
     * ADDUSERAPI.
     */
    case ADDUSERAPI = 'Ajout utilisateur via API';
    /**
     * ADDMASSIVEUSER.
     */
    case ADDMASSIVEUSER = 'Ajout utilisateurs en masse';
    /**
     * UPDATEUSER.
     */
    case UPDATEUSER = 'Modification utilisateur';
    /**
     * UPDATEUSERAPI.
     */
    case UPDATEUSERAPI = 'Modification utilisateur via API';
    /**
     * UPDATEPASSWORD.
     */
    case UPDATEPASSWORD = 'Modification utilisateur avec mot de passe';
    /**
     * RESETPASSWORD.
     */
    case RESETPASSWORD = 'Réinitialisation de mot de passe';
    /**
     * UPDATEPASSWORDAPI.
     */
    case UPDATEPASSWORDAPI = 'Modification utilisateur avec mot de passe via API';
    /**
     * UPDATEMASSIVEUSER.
     */
    case UPDATEMASSIVEUSER = 'Modification utilisateurs en masse';
    /**
     * DEACTIVATEUSER.
     */
    case DEACTIVATEUSER = 'Désactivation utilisateur';
    /**
     * DEACTIVATEMASSIVEUSER.
     */
    case DEACTIVATEMASSIVEUSER = 'Désactivation utilisateurs en masse';
    /**
     * REACTIVATEUSER.
     */
    case REACTIVATEUSER = 'Réactivation utilisateur';
    /**
     * DELETEUSER.
     */
    case DELETEUSER = 'Suppression utilisateur';
    /**
     * DELETEMASSIVEUSER.
     */
    case DELETEMASSIVEUSER = 'Suppression utilisateurs en masse';
    /**
     * ADDORGANIZATION.
     */
    case ADDORGANIZATION = 'Ajout organisation';
    /**
     * DELETEORGANIZATION.
     */
    case DELETEORGANIZATION = 'Suppression organisation';
    /**
     * EDITORGANIZATIONSIREN.
     */
    case EDITORGANIZATIONSIREN = 'Modification SIREN organisation';
    /**
     * EDITORGANIZATIONSIRET.
     */
    case EDITORGANIZATIONSIRET = 'Modification SIRET organisation';
}
