import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());
const { passwordStrength } = await server.ssrLoadModule('/resources/js/Components/PasswordStrength.jsx');

test('password strength reflects length and character types', () => {
    assert.equal(passwordStrength(''), null);
    assert.equal(passwordStrength('abcdefgh'), 'Rendah');
    assert.equal(passwordStrength('Ab1!'), 'Rendah');
    assert.equal(passwordStrength('abcdefgh1'), 'Sedang');
    assert.equal(passwordStrength('Abcdef1!'), 'Kuat');
    assert.equal(passwordStrength('Abcdef1 '), 'Sedang');
});
