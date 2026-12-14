// Build, check and archive the same release files using .distignore.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { pipeline } = require('node:stream/promises');
const { ZipFile } = require('yazl');
const { checkPlugin } = require('./plugin-check');

async function packagePlugin({ root = path.resolve(__dirname, '..'), skipPluginCheck = false, run = spawnSync, env = process.env } = {}) {
    const { name } = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
    if (!/^[a-z0-9][a-z0-9-]*$/.test(name)) throw new Error('Invalid plugin package name.');
    const dist = path.join(root, 'dist');
    const output = path.join(dist, name + '.zip');
    const partial = output + '.tmp';
    const reportPath = path.join(dist, 'plugin-check-report.json');
    fs.mkdirSync(dist, { recursive: true });
    for (const file of [output, partial, reportPath]) fs.rmSync(file, { force: true });
    let temporary;
    try {
        const build = run(process.platform === 'win32' ? 'npm.cmd' : 'npm', ['run', 'build'], { cwd: root, env, stdio: 'inherit' });
        if (build.error || build.status !== 0) throw new Error('Asset build failed. ZIP creation stopped.');
        const patterns = fs.readFileSync(path.join(root, '.distignore'), 'utf8')
            .split(/\r?\n/).map(line => line.trim().replace(/\/$/, ''))
            .filter(line => line && !line.startsWith('#'));
        const matches = patterns.map(pattern => new RegExp('^' + pattern
            .replace(/[.+^$()|[\]{}\\]/g, '\\$&')
            .replace(/\*/g, '.*').replace(/\?/g, '.') + '$'));
        temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'wkodooconn-release-'));
        const staged = path.join(temporary, name);
        const entries = [];
        function stage(directory, prefix = '') {
            for (const entry of fs.readdirSync(directory, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
                const relative = prefix + entry.name;
                if (relative.split('/')[0] === 'dist' || matches.some(pattern => pattern.test(relative) || pattern.test(relative.split('/')[0]))) continue;
                const filename = path.join(directory, entry.name);
                if (entry.isDirectory()) {
                    stage(filename, relative + '/');
                } else if (entry.isFile()) {
                    const destination = path.join(staged, relative);
                    fs.mkdirSync(path.dirname(destination), { recursive: true });
                    fs.copyFileSync(filename, destination);
                    entries.push(relative);
                } else {
                    throw new Error(`Unsupported release entry: ${relative}`);
                }
            }
        }
        stage(root);
        if (skipPluginCheck) {
            console.warn('WARNING: Plugin Check was explicitly skipped. This ZIP has not passed the packaging check.');
        } else {
            console.log('Running Plugin Check on staged release files…');
            checkPlugin({ root, staged, reportPath, run, env });
        }
        const archive = new ZipFile();
        const completed = pipeline(archive.outputStream, fs.createWriteStream(partial));
        try {
            for (const relative of entries) archive.addFile(path.join(staged, relative), name + '/' + relative);
            archive.end();
        } catch (error) {
            archive.outputStream.destroy(error);
        }
        await completed;
        fs.renameSync(partial, output);
        console.log(output);
        return output;
    } catch (error) {
        fs.rmSync(partial, { force: true });
        if (!skipPluginCheck && !fs.existsSync(reportPath)) {
            fs.writeFileSync(reportPath, JSON.stringify([{ file: '', line: 0, column: 0, type: 'ERROR', code: 'packaging_check_failed', message: error.message }], null, 2) + '\n');
        }
        throw error;
    } finally {
        if (temporary) fs.rmSync(temporary, { recursive: true, force: true });
    }
}

if (require.main === module) {
    const args = process.argv.slice(2);
    if (args.some(arg => arg !== '--skip-plugin-check')) {
        console.error('Usage: npm run package -- [--skip-plugin-check]');
        process.exitCode = 1;
    } else {
        packagePlugin({ skipPluginCheck: args.includes('--skip-plugin-check') }).catch(error => {
            console.error(error.message);
            process.exitCode = 1;
        });
    }
}
module.exports = { packagePlugin };
