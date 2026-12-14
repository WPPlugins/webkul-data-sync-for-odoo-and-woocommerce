// Run Plugin Check against the staged release, not the development checkout.
const fs = require('node:fs');
const path = require('node:path');

function parseReport(stdout) {
    const text = stdout.trim();
    // Plugin Check 2.2 returns this message instead of JSON for a clean scan.
    if (text === 'Success: Checks complete. No errors found.') return [];
    const rows = JSON.parse(text);
    if (!Array.isArray(rows) || rows.some(row => !row || !['ERROR', 'WARNING'].includes(row.type)
        || typeof row.code !== 'string' || typeof row.message !== 'string' || typeof row.file !== 'string')) {
        throw new Error('Plugin Check returned an invalid report.');
    }
    return rows;
}

function checkPlugin({ root, staged, reportPath, run, env = process.env }) {
    const args = ['plugin', 'check', staged, '--format=strict-json', '--fields=file,line,column,type,code,message,docs', '--no-color'];
    if (env.WP_PATH) args.push(`--path=${env.WP_PATH}`);
    let executable = env.WP_CLI_BIN;
    if (!executable) {
        const wp = (env.PATH || '').split(path.delimiter).map(dir => path.join(dir, 'wp')).find(file => fs.existsSync(file));
        if (!wp) throw new Error('WP-CLI was not found. Install WP-CLI and Plugin Check 2.2+ before packaging.');
        executable = env.PHP_BINARY || 'php';
        args.unshift(wp);
        // PHP CLI installations may omit the distribution's MySQL socket default.
        const socket = env.WP_DB_SOCKET || (!fs.existsSync('/tmp/mysql.sock') && fs.existsSync('/run/mysqld/mysqld.sock') ? '/run/mysqld/mysqld.sock' : '');
        if (socket) args.unshift('-d', `mysqli.default_socket=${socket}`);
        args.unshift('-d', 'error_reporting=E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED');
    }
    const result = run(executable, args, { cwd: root, env, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024, timeout: 600000 });
    let findings;
    try {
        findings = parseReport(result.stdout || '');
    } catch (error) {
        const detail = result.error?.message || result.stderr?.trim() || error.message;
        throw new Error(`Plugin Check could not finish: ${detail}`);
    }
    if (result.error || result.status !== 0 || result.stderr?.trim()) {
        findings.push({ file: '', line: 0, column: 0, type: 'ERROR', code: 'plugin_check_execution_failed', message: result.error?.message || result.stderr?.trim() || `Plugin Check exited with status ${result.status}.` });
    }
    fs.writeFileSync(reportPath, JSON.stringify(findings, null, 2) + '\n');
    for (const row of findings) {
        console.error(`${row.type}: ${row.file}:${row.line || 0} [${row.code}] ${row.message}`);
    }
    if (result.error || result.status !== 0 || result.stderr?.trim()) {
        throw new Error(`Plugin Check execution failed: ${result.error?.message || result.stderr?.trim() || `exit ${result.status}`}`);
    }
    if (findings.length) {
        throw new Error(`Plugin Check found ${findings.length} error(s)/warning(s). ZIP creation stopped. Report: ${reportPath}`);
    }
    console.log(`Plugin Check passed. Report: ${reportPath}`);
}

module.exports = { checkPlugin, parseReport };
