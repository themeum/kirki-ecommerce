const assert = require('node:assert');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { afterEach, beforeEach, describe, it } = require('node:test');

const SCRIPT = path.resolve(__dirname, '..', 'watch-payments');
const SLUG = 'kirki-ecommerce-demo';

describe('watch-payments', () => {
  let plugins;
  let source;
  let installed;

  const write = (root, file, content) => {
    const target = path.join(root, file);
    fs.mkdirSync(path.dirname(target), { recursive: true });
    fs.writeFileSync(target, content);
  };
  const read = (root, file) => fs.readFileSync(path.join(root, file), 'utf8');
  const exists = (root, file) => fs.existsSync(path.join(root, file));
  const sync = () => execFileSync('sh', [SCRIPT, '--once', plugins], { encoding: 'utf8', stdio: 'pipe' });

  beforeEach(() => {
    plugins = fs.mkdtempSync(path.join(os.tmpdir(), 'watch-payments-'));
    source = path.join(plugins, 'kirki-ecommerce', 'payments', SLUG);
    installed = path.join(plugins, SLUG);

    [source, installed].forEach((root) => {
      write(root, `${SLUG}.php`, 'main');
      write(root, 'src/Demo.php', 'old');
    });
    write(installed, 'vendor/autoload.php', 'built');
  });

  afterEach(() => {
    fs.rmSync(plugins, { recursive: true, force: true });
  });

  it('copies changed and new files', () => {
    write(source, 'src/Demo.php', 'new');
    write(source, 'src/Api/New File.php', 'added');

    const output = sync();

    assert.strictEqual(read(installed, 'src/Demo.php'), 'new');
    assert.strictEqual(read(installed, 'src/Api/New File.php'), 'added');
    assert.match(output, /src\/Demo\.php/);
    assert.match(output, /src\/Api\/New File\.php/);
  });

  it('deletes installed files that are not in the source', () => {
    write(installed, 'src/Removed.php', 'x');

    sync();

    assert.strictEqual(exists(installed, 'src/Removed.php'), false);
  });

  it('does not change vendor or copy excluded files', () => {
    write(source, 'vendor/autoload.php', 'source');
    write(source, 'composer.lock', '{}');

    const output = sync();

    assert.strictEqual(read(installed, 'vendor/autoload.php'), 'built');
    assert.strictEqual(exists(installed, 'composer.lock'), false);
    assert.strictEqual(output, '');
  });

  it('does not create a gateway that is not installed', () => {
    fs.rmSync(installed, { recursive: true });

    sync();

    assert.strictEqual(fs.existsSync(installed), false);
  });

  it('does not change an installed gateway when its source has no main file', () => {
    fs.rmSync(source, { recursive: true });
    write(source, 'vendor/autoload.php', 'source');

    sync();

    assert.strictEqual(read(installed, `${SLUG}.php`), 'main');
    assert.strictEqual(read(installed, 'src/Demo.php'), 'old');
  });

  it('skips a symlinked gateway and does not change its target', () => {
    const target = path.join(plugins, 'elsewhere');
    fs.renameSync(installed, target);
    fs.symlinkSync(target, installed);
    write(source, 'src/Demo.php', 'new');

    const output = sync();

    assert.strictEqual(read(target, 'src/Demo.php'), 'old');
    assert.match(output, /symlink/);
  });

  it('never changes the source', () => {
    write(source, 'src/Demo.php', 'new');
    write(installed, 'src/Removed.php', 'x');

    sync();

    assert.strictEqual(read(source, 'src/Demo.php'), 'new');
    assert.deepStrictEqual(fs.readdirSync(source).sort(), [`${SLUG}.php`, 'src']);
    assert.deepStrictEqual(fs.readdirSync(path.join(source, 'src')), ['Demo.php']);
  });
});
