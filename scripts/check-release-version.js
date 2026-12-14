// Reject release tags that disagree with distributed version metadata.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const pkg = require(path.join(root, 'package.json'));
const header = fs.readFileSync(path.join(root, pkg.name + '.php'), 'utf8');
const readme = fs.readFileSync(path.join(root, 'readme.txt'), 'utf8');
const plugin = header.match(/^\s*\*\s*Version:\s*(\S+)/m);
const stable = readme.match(/^Stable tag:\s*(\S+)/m);
if (!plugin || !stable) {
    throw new Error('Missing plugin/readme version');
}
const versions = new Set([pkg.version, plugin[1], stable[1]]);
const ref = process.env.RELEASE_REF || '';
if (ref.startsWith('refs/tags/v')) {
    versions.add(ref.slice('refs/tags/v'.length));
}
if (versions.size !== 1) {
    throw new Error('Version mismatch: ' + [...versions].join(', '));
}
console.log('Version metadata matches: ' + pkg.version);
