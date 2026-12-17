import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { LANGUAGES, SHARED, TRANSLATIONS } from './translations.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const joomla = join(root, 'joomla-plugin')
const typo3Language = join(root, 'typo3-extension/getaddshare/Resources/Private/Language/BackendModule')

const XLF_KEYS = {
  'contact.title': 'COM_GETADDSHARE_CONTACT_TITLE',
  'contact.recipient': 'COM_GETADDSHARE_CONTACT_RECIPIENT',
  'contact.description': 'COM_GETADDSHARE_CONTACT_DESCRIPTION',
}

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" }
const decode = (text) => text.replace(/&(?:#(\d+)|#x([0-9a-f]+)|(amp|lt|gt|quot|apos));/gi, (_, dec, hex, name) =>
  dec ? String.fromCodePoint(Number(dec)) : hex ? String.fromCodePoint(parseInt(hex, 16)) : ENTITIES[name.toLowerCase()])

function readContactStrings(locale) {
  const file = join(typo3Language, locale === 'en' ? 'locallang.xlf' : `${locale}.locallang.xlf`)
  const xml = readFileSync(file, 'utf8')
  const strings = {}
  for (const [id, key] of Object.entries(XLF_KEYS)) {
    const unit = new RegExp(`<trans-unit id="${id.replace('.', '\\.')}"[^>]*>([\\s\\S]*?)</trans-unit>`).exec(xml)?.[1]
    const text = unit && (/<target[^>]*>([\s\S]*?)<\/target>/.exec(unit)?.[1] ?? /<source[^>]*>([\s\S]*?)<\/source>/.exec(unit)?.[1])
    if (!text) throw new Error(`Übersetzung fehlt: ${locale} ${id}`)
    strings[key] = decode(text.trim()).replaceAll('TYPO3', 'Joomla')
  }
  return strings
}

const quote = (value) => `"${value.replaceAll('"', '"_QQ_"').replace(/\r?\n/g, ' ')}"`
const ini = (header, entries) => `; ${header}\n; (C) 2026 getaddshare\n; GNU General Public License version 2 or later\n; Note: All ini files need to be saved as UTF-8\n\n${entries.map(([key, value]) => `${key}=${quote(value)}`).join('\n')}\n`
const pick = (strings, keys) => keys.map((key) => {
  if (!(key in strings)) throw new Error(`Sprachschlüssel fehlt: ${key}`)
  return [key, strings[key]]
})
function write(path, content) {
  mkdirSync(dirname(path), { recursive: true })
  writeFileSync(path, content)
}

const adminKeys = [
  'COM_GETADDSHARE', 'COM_GETADDSHARE_MENU', 'COM_GETADDSHARE_XML_DESCRIPTION', 'COM_GETADDSHARE_TITLE', 'COM_GETADDSHARE_INTRO',
  'COM_GETADDSHARE_HELP_TITLE', 'COM_GETADDSHARE_HELP_AUTO', 'COM_GETADDSHARE_HELP_TAG', 'COM_GETADDSHARE_HELP_PLUGIN',
  'COM_GETADDSHARE_OPEN_PLUGIN', 'COM_GETADDSHARE_PLUGIN_DISABLED', 'COM_GETADDSHARE_CONTACT_TITLE', 'COM_GETADDSHARE_CONTACT_RECIPIENT',
  'COM_GETADDSHARE_CONTACT_DESCRIPTION', 'COM_GETADDSHARE_IFRAME_TITLE', 'COM_GETADDSHARE_SAVE_SUCCESS', 'COM_GETADDSHARE_SAVE_FAILED',
  'COM_GETADDSHARE_MAIL_SUBJECT', 'COM_GETADDSHARE_MAIL_PAGE',
]
const sysKeys = ['COM_GETADDSHARE', 'COM_GETADDSHARE_MENU', 'COM_GETADDSHARE_XML_DESCRIPTION']
const siteKeys = ['COM_GETADDSHARE_MAIL_SUBJECT', 'COM_GETADDSHARE_MAIL_PAGE']
const pluginKeys = ['PLG_SYSTEM_GETADDSHARE', 'PLG_SYSTEM_GETADDSHARE_XML_DESCRIPTION']
const packageKeys = ['PKG_GETADDSHARE', 'PKG_GETADDSHARE_XML_DESCRIPTION', 'PKG_GETADDSHARE_REQUIREMENTS']

for (const [locale, tag] of Object.entries(LANGUAGES)) {
  const strings = { ...SHARED, ...TRANSLATIONS[locale], ...readContactStrings(locale) }
  const component = (scope) => `${tag} ${scope}`

  write(join(joomla, `com_getaddshare/admin/language/${tag}/com_getaddshare.ini`), ini(component('com_getaddshare'), pick(strings, adminKeys)))
  write(join(joomla, `com_getaddshare/admin/language/${tag}/com_getaddshare.sys.ini`), ini(component('com_getaddshare system'), pick(strings, sysKeys)))
  write(join(joomla, `com_getaddshare/site/language/${tag}/com_getaddshare.ini`), ini(component('com_getaddshare site'), pick(strings, siteKeys)))
  write(join(joomla, `plg_system_getaddshare/language/${tag}/plg_system_getaddshare.ini`), ini(component('plg_system_getaddshare'), pick(strings, pluginKeys)))
  write(join(joomla, `plg_system_getaddshare/language/${tag}/plg_system_getaddshare.sys.ini`), ini(component('plg_system_getaddshare system'), pick(strings, pluginKeys)))
  write(join(joomla, `pkg_getaddshare/language/${tag}/pkg_getaddshare.sys.ini`), ini(component('pkg_getaddshare system'), pick(strings, packageKeys)))
}

console.log(`Joomla-Sprachdateien erzeugt: ${Object.keys(LANGUAGES).length} Sprachen`)
