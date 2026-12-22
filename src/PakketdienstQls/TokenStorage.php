<?php

namespace Grip\PakketdienstQls;

/**
 * Keeps an access token between requests / processes.
 */
interface TokenStorage
{

    /**
     * @return array|null token data as passed to save(), or null if there is none
     */
    public function load();

    /**
     * @param array $tokenData with keys 'access_token' (string) and 'expires' (unix timestamp)
     */
    public function save(array $tokenData);
}
