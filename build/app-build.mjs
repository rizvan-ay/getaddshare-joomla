import { build } from 'esbuild'
import { createHash } from 'node:crypto'
import postcss from 'postcss'
import tailwind from '@tailwindcss/postcss'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const buildDir = dirname(fileURLToPath(import.meta.url))
const appDir = resolve(buildDir, '../media/app')
mkdirSync(appDir, { recursive: true })

const nextShims = {
  name: 'joomla-next-shims',
  setup(context) {
    context.onResolve({ filter: /^next\/(image|navigation)$/ }, (args) => ({ path: args.path, namespace: 'next-shim' }))
    context.onLoad({ filter: /.*/, namespace: 'next-shim' }, ({ path }) => path === 'next/image'
      ? { resolveDir: buildDir, contents: `import React from 'react'; export default function Image({ priority, unoptimized, ...props }) { return React.createElement('img', props); }` }
      : { contents: `export function usePathname() { return document.documentElement.dataset.getaddshareFrame === 'studio' ? '/wp-studio' : '/embed'; }` })
  },
}

await build({
  absWorkingDir: buildDir,
  entryPoints: ['Source/scripts/wordpress-app.tsx'],
  outfile: join(appDir, 'widget.js'),
  bundle: true,
  minify: true,
  format: 'iife',
  platform: 'browser',
  target: ['es2020'],
  jsx: 'automatic',
  tsconfig: join(buildDir, 'tsconfig.json'),
  plugins: [nextShims],
  define: {
    'process.env.NODE_ENV': '"production"',
    'process.env.NEXT_PUBLIC_BASE_PATH': 'window.__GETADDSHARE_APP_URL__',
  },
})

const cssFile = join(buildDir, 'widget.css')
const css = await postcss([tailwind()]).process(readFileSync(cssFile, 'utf8'), { from: cssFile, to: join(appDir, 'widget.css') })
writeFileSync(join(appDir, 'widget.css'), css.css)
const assetVersion = createHash('sha256').update(readFileSync(join(appDir, 'widget.js'))).update(css.css).digest('hex').slice(0, 12)
for (const [page, title] of [['wp-studio', 'getaddshare Widget Studio'], ['embed', 'getaddshare Widget']]) {
  const dir = join(appDir, page)
  mkdirSync(dir, { recursive: true })
  const frame = page === 'wp-studio' ? 'studio' : 'embed'
  writeFileSync(join(dir, 'index.html'), `<!doctype html><html lang="en" data-getaddshare-frame="${frame}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${title}</title><link rel="stylesheet" href="../widget.css?v=${assetVersion}"><script>window.__GETADDSHARE_APP_URL__=new URL('..',location.href).pathname.replace(/\\/$/,'');</script><script defer src="../widget.js?v=${assetVersion}"></script></head><body><div id="getaddshare-app"></div></body></html>`)
}
