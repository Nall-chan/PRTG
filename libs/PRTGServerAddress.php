<?php

declare(strict_types=1);

namespace prtg;

/*
 * @addtogroup prtg
 * @{
 *
 * @package       PRTG
 * @file          PRTGServerAddress.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.71
 *
 */

/**
 * ServerAddress Trait für PRTGIO und PRTGConfigurator.
 */
trait ServerAddress
{
    /**
     * Liefert die Adresse des PRTG-Servers für die Zusammenfassung (ohne Pfad und Zugangsdaten).
     *
     * @param string $Url URL aus der Eigenschaft Host des IO
     * @return string Adresse, leer wenn die URL keinen Host enthält
     */
    private function GetServerAddress(string $Url): string
    {
        $Host = parse_url($Url, PHP_URL_HOST);
        if (!is_string($Host) || ($Host == '')) {
            return '';
        }
        $Scheme = parse_url($Url, PHP_URL_SCHEME) ?? 'http';
        $Port = parse_url($Url, PHP_URL_PORT);
        return $Scheme . '://' . $Host . (is_int($Port) ? ':' . $Port : '');
    }
}

/* @} */
