<?php

declare(strict_types=1);

/*
 * The php preset is a predefined set of expectations.
 * It avoids the usage of die, var_dump, and similar functions, and ensures you are not using deprecated PHP functions.
 *
 * @see https://pestphp.com/docs/arch-testing#content-php
 */
arch('uses php')->preset()->php();

/*
 * Later, we could use the security and strict presets (with customized rules)
 * to ensure we are using the best practices.
 *
 * @see https://pestphp.com/docs/arch-testing
 * @see https://github.com/pestphp/pest/tree/4.x/src/ArchPresets
 * @example arch('uses security preset (but ignore md5 usage')->preset()->security()->ignoring(['md5', 'sha1']);
 * @example arch('uses strict')->preset()->strict();
 */
