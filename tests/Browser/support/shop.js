import { execFileSync, spawn } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const APP = resolve(import.meta.dirname, '../app');
const AUTOLOAD = process.env.DESK_AUTOLOAD || resolve(import.meta.dirname, '../../../vendor/autoload.php');
const KEPT = ['schema/database.sqlite', 'storage/framework/sessions', 'storage/app', 'public/storage'];

/** An application with Desk in a folder of its own, served on a port of its own. */
export class Shop {
    constructor(teams) {
        this.env = { ...process.env, DESK_AUTOLOAD: AUTOLOAD, DESK_TEAMS: teams ? '1' : '', PHP_CLI_SERVER_WORKERS: '4' };
        this.folder = mkdtempSync(join(tmpdir(), 'desk-'));
    }

    async open() {
        cpSync(APP, this.folder, { recursive: true });

        for (const name of ['app', 'logs', 'framework/cache/data', 'framework/sessions', 'framework/views']) {
            mkdirSync(join(this.folder, 'storage', name), { recursive: true });
        }

        mkdirSync(join(this.folder, 'public/storage'), { recursive: true });
        execFileSync('touch', [join(this.folder, 'schema/database.sqlite')]);
        execFileSync('php', ['prepare.php'], { cwd: this.folder, env: this.env, stdio: ['ignore', 'pipe', 'inherit'] });

        const port = await freePort();
        this.url = `http://127.0.0.1:${port}`;
        this.server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', 'public', 'server.php'], { cwd: this.folder, env: this.env, stdio: 'ignore', detached: true });

        for (let tries = 0; tries < 100; tries++) {
            if (await fetch(`${this.url}/desk/login`).then((answer) => answer.ok, () => false)) {
                return this;
            }

            await new Promise((done) => setTimeout(done, 100));
        }

        throw new Error(`The shop does not answer.\n${this.log()}`);
    }

    /** Keep the current rows, files and logins as the state that every test starts with. */
    keep() {
        KEPT.forEach((name) => cpSync(join(this.folder, name), join(this.folder, 'kept', name), { recursive: true }));
    }

    reset() {
        for (const name of [...KEPT, 'storage/framework/cache/data', 'storage/logs']) {
            rmSync(join(this.folder, name), { recursive: true, force: true });
        }

        KEPT.forEach((name) => cpSync(join(this.folder, 'kept', name), join(this.folder, name), { recursive: true }));
        ['storage/framework/cache/data', 'storage/logs'].forEach((name) => mkdirSync(join(this.folder, name), { recursive: true }));
    }

    log() {
        const file = join(this.folder, 'storage/logs/doppar.log');

        return existsSync(file) ? readFileSync(file, 'utf8').slice(0, 3000) : '';
    }

    close() {
        if (this.server) {
            try {
                process.kill(-this.server.pid);
            } catch {
                this.server.kill();
            }
        }

        rmSync(this.folder, { recursive: true, force: true });
    }
}

function freePort() {
    return new Promise((done, fail) => {
        const server = createServer().once('error', fail).listen(0, '127.0.0.1', () => {
            const { port } = server.address();
            server.close(() => done(port));
        });
    });
}
