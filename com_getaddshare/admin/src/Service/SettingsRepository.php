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
use Joomla\String\StringHelper;

\defined('_JEXEC') or die;

/**
 * Persists the Widget Studio configuration in a single database row.
 *
 * The same sanitising rules are applied on write and on read, so a manipulated row can never
 * inject unexpected attributes into the widget iframe URL.
 */
final class SettingsRepository
{
    public const TABLE = '#__getaddshare_settings';

    private const ROW_ID = 1;
    private const MODES = ['share', 'follow', 'contact'];
    private const ATTRIBUTES = [
        'mode', 'lang', 'layout', 'size', 'style', 'shape', 'icon-color', 'labels', 'height',
        'networks', 'desktop-position', 'mobile-position', 'profiles', 'contact',
    ];
    private const MAX_JSON_BYTES = 100000;

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public static function create(): self
    {
        return new self(Factory::getContainer()->get(DatabaseInterface::class));
    }

    /**
     * @return array{recipient: string, state: array, widgets: array<string, array{enabled: bool, attributes: array}>}
     */
    public function load(): array
    {
        $defaults = [
            'recipient' => $this->sanitizeEmail((string) Factory::getApplication()->get('mailfrom', '')),
            'state'     => [],
            'widgets'   => [
                'share'   => ['enabled' => false, 'attributes' => []],
                'follow'  => ['enabled' => false, 'attributes' => []],
                'contact' => ['enabled' => false, 'attributes' => []],
            ],
        ];

        try {
            $id    = self::ROW_ID;
            $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('settings'))
                ->from($this->db->quoteName(self::TABLE))
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $this->db->setQuery($query);
            $raw = $this->db->loadResult();
        } catch (\Throwable) {
            return $defaults;
        }

        if (!\is_string($raw) || $raw === '') {
            return $defaults;
        }

        $stored = json_decode($raw, true);

        if (!\is_array($stored)) {
            return $defaults;
        }

        return [
            'recipient' => $this->sanitizeEmail($stored['recipient'] ?? $defaults['recipient']),
            'state'     => \is_array($stored['state'] ?? null) ? $this->sanitizeTree($stored['state']) : [],
            'widgets'   => $this->sanitizeWidgets($stored['widgets'] ?? []),
        ];
    }

    /**
     * @throws \LengthException When the configuration exceeds the storage limit.
     * @throws \JsonException   When the configuration cannot be encoded.
     */
    public function save(array $state, array $widgets, string $recipient): void
    {
        $settings = [
            'recipient' => $this->sanitizeEmail($recipient),
            'state'     => $this->sanitizeTree($state),
            'widgets'   => $this->sanitizeWidgets($widgets),
        ];
        $encoded = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (\strlen($encoded) > self::MAX_JSON_BYTES) {
            throw new \LengthException('The widget configuration is too large.');
        }

        $now = Factory::getDate()->toSql();

        if ($this->rowExists()) {
            $this->update($encoded, $now);

            return;
        }

        try {
            $this->insert($encoded, $now);
        } catch (\Throwable $exception) {
            // A concurrent request may have created the row between the check and the insert.
            if (!$this->rowExists()) {
                throw $exception;
            }

            $this->update($encoded, $now);
        }
    }

    private function rowExists(): bool
    {
        $id    = self::ROW_ID;
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($query);

        return (bool) $this->db->loadResult();
    }

    private function update(string $encoded, string $now): void
    {
        $id    = self::ROW_ID;
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('settings') . ' = :settings')
            ->set($this->db->quoteName('modified') . ' = :modified')
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':settings', $encoded)
            ->bind(':modified', $now)
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    private function insert(string $encoded, string $now): void
    {
        $id    = self::ROW_ID;
        $query = $this->db->getQuery(true)
            ->insert($this->db->quoteName(self::TABLE))
            ->columns($this->db->quoteName(['id', 'settings', 'created', 'modified']))
            ->values(':id, :settings, :created, :modified')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':settings', $encoded)
            ->bind(':created', $now)
            ->bind(':modified', $now);
        $this->db->setQuery($query)->execute();
    }

    private function sanitizeWidgets(mixed $widgets): array
    {
        $clean = [];

        foreach (self::MODES as $mode) {
            $widget     = \is_array($widgets) && \is_array($widgets[$mode] ?? null) ? $widgets[$mode] : [];
            $attributes = \is_array($widget['attributes'] ?? null) ? $widget['attributes'] : [];
            $safe       = [];

            foreach (self::ATTRIBUTES as $name) {
                $value = $attributes[$name] ?? null;

                if (!\is_scalar($value)) {
                    continue;
                }

                $value = StringHelper::substr((string) $value, 0, $name === 'contact' ? 40000 : 20000);

                if ($name === 'contact') {
                    $decoded = json_decode($value, true);

                    if (!\is_array($decoded)) {
                        continue;
                    }

                    $value = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                    if (!\is_string($value)) {
                        continue;
                    }
                }

                if ($name === 'mode' && $value !== $mode) {
                    continue;
                }

                if ($name === 'height') {
                    $value = (string) min(2000, max(40, (int) $value));
                }

                $safe[$name] = $value;
            }

            $safe['mode']  = $mode;
            $clean[$mode] = [
                'enabled'    => ($widget['enabled'] ?? false) === true,
                'attributes' => $safe,
            ];
        }

        return $clean;
    }

    private function sanitizeTree(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 12) {
            return null;
        }

        if (\is_bool($value) || \is_int($value) || \is_float($value) || $value === null) {
            return $value;
        }

        if (\is_string($value)) {
            return StringHelper::substr($value, 0, 20000);
        }

        if (!\is_array($value)) {
            return null;
        }

        $clean = [];

        foreach (\array_slice($value, 0, 300, true) as $key => $item) {
            $safeKey = \is_string($key)
                ? preg_replace('/[^A-Za-z0-9_-]/', '', StringHelper::substr($key, 0, 80))
                : (int) $key;

            if ($safeKey === '' || $safeKey === null) {
                continue;
            }

            $clean[$safeKey] = $this->sanitizeTree($item, $depth + 1);
        }

        return $clean;
    }

    private function sanitizeEmail(mixed $email): string
    {
        $email = \is_string($email) ? trim($email) : '';

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }
}
