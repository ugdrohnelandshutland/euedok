// Rendert social-preview.html als PNG (1280×640) für GitHub → Settings → Social preview
// Aufruf: node design/github/render.mjs
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

// Puppeteer liegt im html2pdf-Werkzeug (Standard: ~/tools/html2pdf), anderer Ort über HTML2PDF_DIR
const tool = process.env.HTML2PDF_DIR || path.join(os.homedir(), 'tools/html2pdf');
process.env.PUPPETEER_CACHE_DIR ??= path.join(tool, '.cache');
const puppeteer = createRequire(path.join(tool, 'package.json'))('puppeteer');
const here = path.dirname(fileURLToPath(import.meta.url));

const browser = await puppeteer.launch({ headless: 'shell' });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 640, deviceScaleFactor: 1 });
await page.goto(pathToFileURL(path.join(here, 'social-preview.html')).href, { waitUntil: 'networkidle0' });
await page.screenshot({ path: path.join(here, 'social-preview.png') });
await browser.close();
console.log('social-preview.png');
