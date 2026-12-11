<?php

declare(strict_types=1);

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)->group('service')->in('Unit/Service');
pest()->extend(TestCase::class)->group('console')->in('Unit/Console');
pest()->extend(TestCase::class)->group('lib')->in('Unit/Lib');
pest()->extend(TestCase::class)->group('app')->in('Unit/App');
pest()->extend(TestCase::class)->group('middleware')->in('Unit/Middleware');
pest()->extend(TestCase::class)->group('dto')->in('Unit/Dto');
pest()->extend(TestCase::class)->group('controller')->in('Unit/Controller');
pest()->extend(TestCase::class)->group('view')->in('Unit/View');
