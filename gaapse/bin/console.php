#!/usr/bin/env php
<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Symfony\Component\Console\Application;

// Bootstrapping settings and main container dependencies definitions
$container = require_once dirname(__DIR__, 1) . '/src/App/bootstrap/bootstrap.php';

$console = $container->get(Application::class);
$console->run();
