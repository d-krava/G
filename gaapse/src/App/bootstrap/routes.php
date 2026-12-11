<?php

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Gaapse\Controller\Action\ApplicationActionController;
use Gaapse\Controller\Action\AuthenticationActionController;
use Gaapse\Controller\Action\ErrorActionController;
use Gaapse\Controller\Action\LogActionController;
use Gaapse\Controller\Action\OrganizationActionController;
use Gaapse\Controller\Action\OrganizationsAssociationActionController;
use Gaapse\Controller\Action\ResetPasswordActionController;
use Gaapse\Controller\Action\UserActionController;
use Gaapse\Controller\Api\CspReportController;
use Gaapse\Controller\Api\v1\OrganizationAPIController;
use Gaapse\Controller\Api\v1\ReportApiController;
use Gaapse\Controller\Api\v1\UserAPIController;
use Gaapse\Controller\View\AccountViewController;
use Gaapse\Controller\View\AdministrationViewController;
use Gaapse\Controller\View\ApiViewController;
use Gaapse\Controller\View\ChangeLogViewController;
use Gaapse\Controller\View\ConfigurationViewController;
use Gaapse\Controller\View\ConnectionViewController;
use Gaapse\Controller\View\HelpViewController;
use Gaapse\Controller\View\HomeViewController;
use Gaapse\Controller\View\LegalDisclaimerViewController;
use Gaapse\Controller\View\OrganizationsAssociationViewController;
use Gaapse\Controller\View\AdminDiagnosticsViewController;
use Gaapse\Controller\View\ResetPasswordViewController;
use Gaapse\Middleware\ApiAuthorizationMiddleware;
use Gaapse\Middleware\Authentication\AdminGNAuthMiddleware;
use Gaapse\Middleware\Authentication\AnonymousOnlyAuthMiddleware;
use Gaapse\Middleware\Authentication\DomainAdminAuthMiddleware;
use Gaapse\Middleware\Authentication\LoggedInUserAuthMiddleware;
use Gaapse\Middleware\CspReportBodyParsingMiddleware;
use Slim\App;
use Slim\Handlers\Strategies\RequestResponseArgs;
use Slim\Interfaces\RouteCollectorProxyInterface as Group;

return function (App $app): void {

    /**
     * Changing default Route strategy, to have each route placeholder as separete argument
     * @see https://www.slimframework.com/docs/v4/objects/routing.html#route-strategies
     */
    $routeCollector = $app->getRouteCollector();
    $routeCollector->setDefaultInvocationStrategy(new RequestResponseArgs());

    $app->group('', function (Group $group) use ($app): void {
        $group->get('/',                                HomeViewController::class);
        $group->get('/connexion-legacy',                ConnectionViewController::class . ':legacyConnection');
        $group->get('/connexion',                       ConnectionViewController::class)->setName('connection');
        $group->get('/connexion/{organizationName}',    ConnectionViewController::class);
        $group->get('/mentions-legales',                LegalDisclaimerViewController::class);
        $group->get('/journal-modifications',           ChangeLogViewController::class)->setName('changelog');
        $group->get('/aide',                            HelpViewController::class)->setName('help');

        // Connexion / Login Action mapping
        $group->group('/action', function (Group $group): void {
            $group->post('/login',                              AuthenticationActionController::class . ':login');
            $group->get('/logout',                              [AuthenticationActionController::class, 'logout'])->setName('logout');
            $group->get('/openid-connect',                      AuthenticationActionController::class . ':openIdConnect');
            $group->get('/openid-connect/{targetOrganization}', AuthenticationActionController::class . ':openIdConnect');
            $group->get('/check-sso',                           AuthenticationActionController::class . ':checkSso');
            $group->get('/refresh-sso',                         AuthenticationActionController::class . ':refreshSso');
            $group->post('/report/error',                       [ErrorActionController::class, 'report'])->setName('error_report');
        });

        $app->group('/_admin', function (Group $group): void {
            $group->get('/diagnostics', AdminDiagnosticsViewController::class . ':display')->setName('admin_diagnostics');
        })->add(AdminGNAuthMiddleware::class);

        $app->group('', function (Group $group): void {
            $group->get('/administration',                             AdministrationViewController::class . ':displayDomainsAdministration');
            $group->get('/administration/historique',                  AdministrationViewController::class . ':displayHistory');
            $group->post('/action/load/logs',                          LogActionController::class . ':loadLogs');
            $group->get('/administrateur/{organizationName}',          AdministrationViewController::class . ':displayOrganizationAsDomainAdministrator');
            $group->post('/action/load/organizations',                 OrganizationActionController::class . ':load');
            $group->post('/action/add/organization',                   OrganizationActionController::class . ':add');
            $group->post('/action/edit/organization-siret',            OrganizationActionController::class . ':editSiret');
            $group->post('/action/delete/organization',                OrganizationActionController::class . ':delete');
            $group->post('/action/user/massive/update',                UserActionController::class . ':massiveUpdate');
            $group->get('/api',                                        ApiViewController::class);
            $group->get('/configuration',                              ConfigurationViewController::class . ':displayConfiguration')->setName('configuration');
            $group->post('/action/load/organizations-associations',    OrganizationsAssociationActionController::class . ':load');
            $group->get('/configuration/nouveau-regroupement',         OrganizationsAssociationViewController::class . ':create')->setName('create_organizations_association');
            $group->post('/action/add/organizations-association',      OrganizationsAssociationActionController::class . ':add')->setName('action_add_organizations_association');
            $group->get('/configuration/editer-regroupement/{organizationsAssociationUuid:[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}}',  OrganizationsAssociationViewController::class . ':edit')->setName('edit_organizations_association');
            $group->post('/action/edit/organizations-association/{organizationsAssociationUuid:[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}}', OrganizationsAssociationActionController::class . ':edit')->setName('action_edit_organizations_association');
            $group->post('/action/delete/organizations-association',   OrganizationsAssociationActionController::class . ':delete')->setName('delete_organizations_association');
            $group->post('/action/load/applications',                  ApplicationActionController::class . ':load');
            $group->post('/action/add/application',                    ApplicationActionController::class . ':add')->setName('add_application');
            $group->post('/action/edit/application',                   ApplicationActionController::class . ':edit')->setName('edit_application');
            $group->post('/action/delete/application',                 ApplicationActionController::class . ':delete')->setName('delete_application');
            $group->get('/utilisateurs/application/{applicationCode}', ConfigurationViewController::class . ':displayUsersByApplication')->setName('display_users_by_application');
            $group->post('/action/load/application/users',             ApplicationActionController::class . ':loadUsersByApplication');
            $group->post('/action/add/application/users',              ApplicationActionController::class . ':addUsersToApplication')->setName('add_users_to_application');
            $group->post('/action/remove/application/user',            ApplicationActionController::class . ':removeUserFromApplication')->setName('remove_application_user');
            $group->post('/action/remove/application/users',           ApplicationActionController::class . ':removeSelectedUsersFromApplication')->setName('remove_application_selected_users');
        })->add(AdminGNAuthMiddleware::class);

        $app->group('', function (Group $group): void {
            $group->get('/administration/{organizationName}',               AdministrationViewController::class . ':displayOrganizationAdministration');
            $group->get('/mes-domaines',                                    AdministrationViewController::class . ':displayDelegatedOrganizationsAdministration')->setName('delegated_domains');
            $group->get('/mes-domaines/historique',                         AdministrationViewController::class . ':displayDelegatedOrganizationsHistory')->setName('delegated_domains_history');
            $group->get('/administrateur/{organizationName}/historique',    AdministrationViewController::class . ':displayDomainHistory');
            $group->post('/action/load/users',                              UserActionController::class . ':load');
            $group->post('/action/user/add',                                UserActionController::class . ':add');
            $group->post('/action/user/edit',                               UserActionController::class . ':update');
            $group->post('/action/user/deactivate',                         UserActionController::class . ':deactivate');
            $group->post('/action/user/reactivate',                         UserActionController::class . ':reactivate');
            $group->post('/action/user/delete',                             UserActionController::class . ':delete');
            $group->post('/action/load/signature-info',                     UserActionController::class . ':loadSignatureInfos');
            $group->post('/action/user/massive/add',                        UserActionController::class . ':massiveAdd');
            $group->post('/action/load/logs/{organizationName}',            LogActionController::class . ':loadLogsDomain');
            $group->post('/action/load/logs/{organizationName}/{uid}',      LogActionController::class . ':loadUserLogs');
            $group->post('/action/user/selected/deactivate',                UserActionController::class . ':selectedDeactivate');
            $group->post('/action/user/selected/delete',                    UserActionController::class . ':selectedDelete');
            $group->post('/action/user/organizations-associations-membership', UserActionController::class . ':loadOrganizationsAssociationsMembership');
            $group->post('/action/load/delegated-organizations',        OrganizationActionController::class . ':loadDelegatedOrganizations')->setName('action_load_delegated_organizations');
            $group->post('/action/load/delegated-logs',                 LogActionController::class . ':loadDelegatedDomainsLogs')->setName('action_load_delegated_logs');
        })->add(DomainAdminAuthMiddleware::class);

        $app->group('', function (Group $group): void {
            $group->get('/compte', AccountViewController::class);
            $group->post('/action/user/update',                         UserActionController::class . ':accountUpdate');
        })->add(LoggedInUserAuthMiddleware::class);

        $group->group('/reinitialisation-mot-de-passe', function (Group $group): void {
            $group->get('',                                 ResetPasswordViewController::class . ':showRequestForm')->setName('reset_password_request');
            $group->post('',                                ResetPasswordActionController::class . ':handleRequest');
            $group->post('/canal',                          ResetPasswordActionController::class . ':handleRequestCanal')->setName('reset_password_request_canal');
            $group->get('/erreur',                          ResetPasswordViewController::class . ':showRequestFailure')->setName('reset_password_request_failure');
            $group->get('/succes',                          ResetPasswordViewController::class . ':showRequestSuccess')->setName('reset_password_request_success');
            $group->get('/envoye',                          ResetPasswordViewController::class . ':showRequestLinkSent')->setName('reset_password_link_sent');
            $group->get('/{token:[0-9a-fA-F]{64}}',         ResetPasswordViewController::class . ':showResetForm')->setName('reset_password_form');
            $group->post('/{token:[0-9a-fA-F]{64}}',        ResetPasswordActionController::class . ':handleReset');
            $group->get('/{token:[0-9a-fA-F]{64}}/succes',  ResetPasswordViewController::class . ':showResetFormSuccess')->setName('reset_password_form_success');
        })->add(AnonymousOnlyAuthMiddleware::class);
    })->add('csrf');

    // Routing API methods
    $app->group('/api/v1', function (Group $group): void {
        $group->group('/utilisateur', function (Group $group): void {
            // Add a new user
            $group->post('', UserAPIController::class . ':addUser');
            // Update user information (password included when provided)
            $group->put('', UserAPIController::class . ':updateUser');
            // Change password for a specific user
            $group->patch('', UserAPIController::class . ':updatePassword');
            // Get User manual signature Image
            $group->post('/signature', UserAPIController::class . ':getSignatureInfos');
        });

        $group->group('/collectivite', function (Group $group): void {
            // Create organization (SIRET required)
            $group->post('',                    OrganizationAPIController::class . ':addOrganization');
            // List organizations
            $group->get('',                     OrganizationAPIController::class . ':getOrganizations');
            // Update organization SIRET
            $group->patch('/{organizationName}', OrganizationAPIController::class . ':updateOrganizationSiret');
            // Get organization by name (improved path param with regex constraint)
            $group->get('/{organizationName}',  OrganizationAPIController::class . ':getOrganizationByName');
        });

        $group->group('/rapport', function (Group $group): void {
            // organizations data
            $group->get('/collectivites', [ReportApiController::class, 'getReportOrganizationsData']);
            $group->get('/collectivite/{organizationName}/types-de-compte', [ReportApiController::class, 'getReportOrganizationAccountTypesData'])
                ->setInvocationStrategy(new RequestResponseArgs());
            $group->get('/collectivite/{organizationName}/liste-utilisateurs', [ReportApiController::class, 'getReportOrganizationAccountList'])
                ->setInvocationStrategy(new RequestResponseArgs());
        });
    })->add(ApiAuthorizationMiddleware::class);

    // Route pour collecter les violations CSP
    $app->post('/api/csp-report', CspReportController::class)
        ->add(CspReportBodyParsingMiddleware::class)
        ->setName('csp_report')
    ;
};
