<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Administrator\Service;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * Short-lived key/value storage for captcha answers and per-IP rate limits.
 *
 * It uses a dedicated table instead of the Joomla cache, because the cache can be disabled
 * and would then silently turn the captcha and the rate limit off.
 */
final class TransientStore
{
    public const TABLE = '#__getaddshare_transients';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public static function create(): self
    {
        return new self(Factory::getContainer()->get(DatabaseInterface::class));
    }

    /**
     * Stores a value only when the key is free or expired. Returns false when it is still in use.
     */
    public function add(string $key, string $value, int $ttl): bool
    {
        $this->purge($key);

        try {
            $this->insert($key, $value, $ttl);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Stores a value and replaces any existing entry for the key.
     */
    public function put(string $key, string $value, int $ttl): void
    {
        $this->delete($key);
        $this->insert($key, $value, $ttl);
    }

    /**
     * Returns a value and removes it in the same step, so it can be used exactly once.
     */
    public function take(string $key): ?string
    {
        $now   = time();
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('item_value'))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('item_key') . ' = :key')
            ->where($this->db->quoteName('expires') . ' >= :now')
            ->bind(':key', $key)
            ->bind(':now', $now, ParameterType::INTEGER);
        $this->db->setQuery($query);
        $value = $this->db->loadResult();

        if (!\is_string($value)) {
            $this->delete($key);

            return null;
        }

        $this->delete($key);

        return $this->db->getAffectedRows() === 1 ? $value : null;
    }

    private function insert(string $key, string $value, int $ttl): void
    {
        $expires = time() + max(1, $ttl);
        $query   = $this->db->getQuery(true)
            ->insert($this->db->quoteName(self::TABLE))
            ->columns($this->db->quoteName(['item_key', 'item_value', 'expires']))
            ->values(':key, :value, :expires')
            ->bind(':key', $key)
            ->bind(':value', $value)
            ->bind(':expires', $expires, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        if (random_int(1, 25) === 1) {
            $this->purgeExpired();
        }
    }

    private function delete(string $key): void
    {
        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('item_key') . ' = :key')
            ->bind(':key', $key);
        $this->db->setQuery($query)->execute();
    }

    private function purge(string $key): void
    {
        $now   = time();
        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('item_key') . ' = :key')
            ->where($this->db->quoteName('expires') . ' < :now')
            ->bind(':key', $key)
            ->bind(':now', $now, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    private function purgeExpired(): void
    {
        $now   = time();
        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('expires') . ' < :now')
            ->bind(':now', $now, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }
}
