#!/usr/bin/env node
/**
 * Нэг тушаалаар шинэ хувилбар гаргана.
 *
 *   npm run release           # 1.6.6 → 1.6.7
 *   npm run release 1.7.0     # тодорхой хувилбар
 *   npm run release -- --notes "Юу өөрчлөгдсөн"
 *
 * Хийх зүйл:
 *   1. package.json-ы хувилбарыг ахиулна
 *   2. electron-builder-ээр суулгац бүтээнэ
 *   3. Суулгацыг resources/desktop/ руу хуулна
 *   4. version.json бичнэ — хувилбар, хэмжээ, sha256, огноо
 *
 * Үүний дараа git commit + push хийхэд л суусан бүх програм
 * шинэ хувилбарыг өөрөө олж, татаж, суулгана.
 */

const { execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

const appDir = path.resolve(__dirname, '..');
const siteDir = path.resolve(appDir, '..');
const outDir = path.join(siteDir, 'resources', 'desktop');
const installer = 'Manage-Dornogovi-Setup.exe';

const args = process.argv.slice(2);
const notesAt = args.indexOf('--notes');
const notes = notesAt === -1 ? '' : String(args[notesAt + 1] ?? '').trim();
const wanted = args.find((a) => /^\d+\.\d+\.\d+$/.test(a)) ?? null;

const say = (text) => process.stdout.write(`${text}\n`);

const pkgFile = path.join(appDir, 'package.json');
const pkg = JSON.parse(fs.readFileSync(pkgFile, 'utf8'));

const nextVersion = () => {
    if (wanted) {
        return wanted;
    }

    const parts = String(pkg.version).split('.').map((n) => parseInt(n, 10) || 0);

    return [parts[0] ?? 1, parts[1] ?? 0, (parts[2] ?? 0) + 1].join('.');
};

const version = nextVersion();

if (version === pkg.version) {
    say(`⚠ Хувилбар ${version} аль хэдийн тавигдсан байна.`);
    process.exit(1);
}

say(`Хувилбар: ${pkg.version} → ${version}`);

pkg.version = version;
fs.writeFileSync(pkgFile, `${JSON.stringify(pkg, null, 4)}\n`, 'utf8');

say('Суулгац бүтээж байна… (хэдэн минут болно)');

/*
 * electron-builder-ийг CLI файлаар нь шууд дуудна. Windows дээр
 * `npx.cmd`-г spawn хийхэд Node 20+ нь EINVAL өгдөг (.cmd файл shell
 * шаарддаг), харин .js нь ямар ч платформ дээр ажиллана.
 */
execFileSync(
    process.execPath,
    [path.join(appDir, 'node_modules', 'electron-builder', 'out', 'cli', 'cli.js'), '--win', '--x64'],
    { cwd: appDir, stdio: 'inherit' },
);

const built = path.join(appDir, 'dist', installer);

if (! fs.existsSync(built)) {
    say(`✖ Суулгац олдсонгүй: ${built}`);
    process.exit(1);
}

fs.mkdirSync(outDir, { recursive: true });
fs.copyFileSync(built, path.join(outDir, installer));

const bytes = fs.readFileSync(path.join(outDir, installer));
const sha256 = crypto.createHash('sha256').update(bytes).digest('hex');

fs.writeFileSync(
    path.join(outDir, 'version.json'),
    `${JSON.stringify({
        version,
        size: bytes.length,
        sha256,
        built_at: new Date().toISOString(),
        notes,
    }, null, 4)}\n`,
    'utf8',
);

say('');
say(`✔ v${version} бэлэн — ${(bytes.length / 1024 / 1024).toFixed(1)} МБ`);
say(`  ${path.join(outDir, installer)}`);
say('');
say('Дараа нь:  git add -A && git commit && git push origin demo');
say('Production руу гармагц суусан програмууд 20 минутын дотор өөрөө шинэчлэгдэнэ.');
