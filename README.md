# getaddshare für Joomla

getaddshare ergänzt Joomla um ein Widget Studio für Social Sharing, Profil-Links und Kontaktformulare. Die Widgets werden im Joomla-Backend eingerichtet und vom System-Plugin auf der Website ausgegeben.

## Paketumfang

Das Installationspaket enthält:

- **Komponente `com_getaddshare`** – Backend-Einstellungen und Widget Studio.
- **System-Plugin `plg_system_getaddshare`** – Ausgabe der gespeicherten Widgets auf der Website.
- **Paket `pkg_getaddshare`** – installiert Komponente und System-Plugin gemeinsam und enthält den Joomla-Update-Server.

## Voraussetzungen

- Joomla 4.4 oder neuer
- PHP 8.1 oder neuer

## Installation

1. Lade das aktuelle Paket von [getaddshare.com](https://getaddshare.com/downloads/getaddshare-joomla.zip) herunter.
2. Öffne in Joomla **System → Installieren → Erweiterungen** und lade die ZIP-Datei hoch.
3. Öffne **Komponenten → getaddshare**, richte deine Widgets im Studio ein und speichere die Einstellungen.

Bei einer Neuinstallation aktiviert das Paket das System-Plugin automatisch. Bei einem Update bleibt der bisherige Aktivierungsstatus des Plugins erhalten.

## Entwicklung und Paket bauen

Die Joomla-Erweiterung wird aus dem Hauptprojekt gebaut. Führe die Befehle im Projektstamm aus:

```bash
pnpm install
pnpm build:joomla-package
```

Der Build erzeugt `public/downloads/getaddshare-joomla.zip`. Dabei werden Sprachdateien und Widget-Assets vorbereitet und die enthaltenen ZIP-Archive geprüft.

### Quellstruktur

```text
joomla-plugin/
├── build/                  # Build- und Sprachgenerierungsskripte
├── com_getaddshare/        # Joomla-Komponente
├── pkg_getaddshare/        # Installationspaket und Update-Logik
└── plg_system_getaddshare/ # System-Plugin zur Widget-Ausgabe
```

`joomla-plugin/` enthält die Quelltexte. Das temporäre Build-Verzeichnis `.joomla-package/` liegt im Projektstamm und wird von Git ignoriert.

## Lizenz

GNU General Public License, Version 2 oder neuer (GPL-2.0-or-later).
