(() => {
    const terminal = document.getElementById('terminal');
    const screen = document.getElementById('screen');
    const input = document.getElementById('command');
    const promptEl = document.getElementById('prompt');

    let cwd = null;
    let regions = [];
    let currentRegion = null;
    let auth = null;
    let promptMode = null;
    let promptData = {};
    let verified = false;
    let tabState = null;

    const COMMAND_ALIASES = {
        cls: 'clear',
        recursos: 'resources',
        edificios: 'buildings',
        construir: 'build',
        ayuda: 'help',
    };

    function formatDirName(name) {
        return String(name || '')
            .replace(/[ñÑ]/g, '\0')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/\0/g, 'Ñ')
            .toUpperCase();
    }

    function currentPath() {
        if (!auth) {
            return 'C:\\';
        }
        if (cwd && currentRegion) {
            return `C:\\REINO\\${formatDirName(currentRegion.nombre)}`;
        }
        return 'C:\\REINO';
    }

    function prompt() {
        return currentPath() + '>';
    }

    function refreshPrompt() {
        promptEl.textContent = prompt();
    }

    function scrollToBottom() {
        terminal.scrollTop = terminal.scrollHeight;
    }

    function line(text = '') {
        const d = document.createElement('div');
        d.textContent = text;
        screen.appendChild(d);
        scrollToBottom();
    }

    function lines(arr) {
        (arr || []).forEach(line);
    }

    function api(action, data = {}) {
        return fetch('api.php?action=' + encodeURIComponent(action), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data),
        }).then(async r => {
            const raw = await r.text();
            let j;
            try {
                j = JSON.parse(raw);
            } catch (_) {
                throw new Error(
                    'El servidor devolvió una respuesta no válida (HTTP ' +
                    r.status +
                    '). Comprueba la ruta de api.php y el registro de errores PHP.'
                );
            }
            if (!r.ok) {
                throw new Error(j.error || 'Error HTTP ' + r.status);
            }
            return j;
        });
    }

    function clean() {
        screen.textContent = '';
        terminal.scrollTop = 0;
        refreshPrompt();
        input.focus();
    }

    function welcome() {
        lines([
            'DOS WEB [Version 1.0]',
            '',
            'Escribe HELP para ver los comandos disponibles.',
            '',
        ]);
        refreshPrompt();
    }

    function showError(e) {
        line(e.message || String(e));
    }

    function showHelp() {
        if (cwd) {
            lines([
                'COMANDOS DISPONIBLES EN REGION:',
                'DIR',
                'CD ..',
                'RESOURCES / RECURSOS',
                'BUILDINGS / EDIFICIOS',
                'BUILD id / CONSTRUIR id',
                'RESET',
                'PWD',
                'CLEAR / CLS',
                'HELP / AYUDA',
                'LOGOUT',
            ]);
            return;
        }

        lines([
            'COMANDOS DISPONIBLES:',
            'DIR',
            'REGIONS',
            'CD nombre_region',
            'EXPLORE',
            'RESOURCES / RECURSOS',
            'RESET',
            'LOGIN',
            'SIGNUP',
            'VERIFY',
            'LOGOUT',
            'PWD',
            'CLEAR / CLS',
            'HELP / AYUDA',
        ]);
    }

    async function loadInit() {
        try {
            const data = await api('init');
            regions = data.regions;
            verified = true;
            line('');
            line('RECURSOS:');
            showResources(data.resources, data.production);
            line('');
            line('REGIONES:');
            regions.forEach(r => {
                line(`${r.nombre} (${r.tipo})`);
            });
        } catch (e) {
            if (!auth) {
                line('Usa LOGIN o SIGNUP para acceder.');
            } else {
                showError(e);
            }
        }
    }

    function showResources(r, p) {
        const names = {
            piedra: 'PIEDRA',
            metal: 'METAL',
            madera: 'MADERA',
            comida: 'COMIDA',
            oro: 'ORO',
            mana: 'MANA',
        };

        for (const k of Object.keys(names)) {
            const amount = Number(r[k] || 0).toFixed(2);
            const production = Number(p?.[k] || 0).toFixed(2);
            line(`${names[k]}: ${amount} (+${production}/h)`);
        }
    }

    async function refreshRegions() {
        try {
            const d = await api('init');
            regions = d.regions;
            return d.regions;
        } catch (e) {
            return regions;
        }
    }

    async function handlePrompt(value) {
        if (promptMode === 'reset-confirm') {
            promptMode = null;
            if (['s', 'si', 'sí', 'y', 'yes'].includes(value.toLowerCase())) {
                const result = await api('reset');
                line(result.message);
                const state = await api('init');
                showResources(state.resources, state.production);
            } else {
                line('RESET cancelado.');
            }
            promptData = {};
            return;
        }

        if (promptMode === 'login-user') {
            promptData.identity = value;
            promptMode = 'login-password';
            line('Contraseña:');
            return;
        }

        if (promptMode === 'login-password') {
            const result = await api('login', {
                identity: promptData.identity,
                password: value,
            });
            auth = true;
            verified = result.verified;
            promptMode = null;
            promptData = {};
            line(result.message);
            if (verified) {
                await loadInit();
            } else {
                line('Usa VERIFY para reenviar la confirmación.');
            }
            return;
        }

        if (promptMode === 'signup-email') {
            promptData.email = value;
            promptMode = 'signup-password';
            line('Contraseña (mínimo 8 caracteres):');
            return;
        }

        if (promptMode === 'signup-password') {
            const result = await api('signup', {
                email: promptData.email,
                password: value,
            });
            auth = true;
            verified = false;
            promptMode = null;
            promptData = {};
            line(result.message);
            await refreshRegions();
            line('Usa VERIFY si el correo no ha llegado.');
        }
    }

    async function execute(raw) {
        const cmd = raw.trim();
        if (!cmd) {
            return;
        }

        line(prompt() + raw);

        if (promptMode) {
            await handlePrompt(cmd);
            refreshPrompt();
            return;
        }

        const parts = cmd.split(/\s+/);
        const rawName = parts[0].toLowerCase();
        const name = COMMAND_ALIASES[rawName] || rawName;
        const arg = parts.slice(1).join(' ');

        try {
            switch (name) {
                case 'help':
                    showHelp();
                    break;

                case 'pwd':
                    line(currentPath());
                    break;

                case 'clear':
                    clean();
                    break;

                case 'dir':
                    if (cwd) {
                        line('CONTENIDO DEL DIRECTORIO:');
                        line('BUILDINGS');
                        line('RESOURCES');
                    } else {
                        line('DIRECTORIO RAIZ:');
                        regions.forEach(r => {
                            line(`<REGION> ${r.nombre}`);
                        });
                        line('LOGIN  SIGNUP  EXPLORE  RESOURCES');
                    }
                    break;

                case 'regions':
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    regions = await refreshRegions();
                    regions.forEach(r => {
                        line(`${r.nombre} (${r.tipo})`);
                    });
                    break;

                case 'cd':
                    if (!arg) {
                        line(currentPath());
                        break;
                    }
                    if (arg === '..') {
                        cwd = null;
                        currentRegion = null;
                        line('Volviendo a raíz.');
                        break;
                    }
                    if (cwd) {
                        throw new Error('Solo puedes salir de una región con CD ..');
                    }
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    const found =
                        regions.find(r => r.nombre.toLowerCase() === arg.toLowerCase()) ||
                        regions.find(r => r.nombre.toLowerCase().includes(arg.toLowerCase()));
                    if (!found) {
                        throw new Error('Región no encontrada. Usa REGIONS o DIR.');
                    }
                    cwd = found.idregion;
                    currentRegion = found;
                    line('Entrando en ' + found.nombre + '.');
                    break;

                case 'login':
                    promptMode = 'login-user';
                    line('Usuario o correo:');
                    break;

                case 'signup':
                    promptMode = 'signup-email';
                    line('Correo:');
                    break;

                case 'verify':
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    const vr = await api('resend');
                    line(vr.message);
                    break;

                case 'reset':
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    if (!verified) {
                        throw new Error('Debes confirmar tu correo. Usa VERIFY.');
                    }
                    promptMode = 'reset-confirm';
                    line('ATENCIÓN: se pondrán a cero todos tus recursos. Tus regiones y edificios se conservarán.');
                    line('¿Quieres continuar? (S/N)');
                    break;

                case 'logout':
                    await api('logout');
                    auth = null;
                    verified = false;
                    cwd = null;
                    currentRegion = null;
                    regions = [];
                    line('Sesión cerrada.');
                    break;

                case 'resources':
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    if (!verified) {
                        throw new Error('Debes confirmar tu correo. Usa VERIFY.');
                    }
                    const st = await api('init');
                    regions = st.regions;
                    showResources(st.resources, st.production);
                    break;

                case 'explore':
                    if (cwd) {
                        throw new Error('EXPLORE solo puede ejecutarse desde la raíz.');
                    }
                    if (!auth) {
                        throw new Error('Debes iniciar sesión.');
                    }
                    if (!verified) {
                        throw new Error('Debes confirmar tu correo. Usa VERIFY.');
                    }
                    const ex = await api('explore');
                    line(ex.message);
                    if (ex.state === 'active') {
                        const mins = Math.floor((ex.remainingSeconds || 0) / 60);
                        line(`PROGRESO: ${ex.progress}% | RESTANTE: ${mins} min`);
                    }
                    if (ex.state === 'finished') {
                        await refreshRegions();
                    }
                    break;

                case 'buildings':
                    if (!cwd) {
                        throw new Error('Entra primero en una región con CD.');
                    }
                    const bd = await api('buildings', { regionId: cwd });
                    if (!bd.buildings.length) {
                        line('No hay edificios configurados.');
                        break;
                    }
                    bd.buildings.forEach(b => {
                        line(`${b.idedificio}. ${b.nombre} NIVEL ${b.nivel} -> ${b.nextLevel}`);
                        line(
                            `  COSTES: PIEDRA ${b.coste_piedra} METAL ${b.coste_metal} MADERA ${b.coste_madera} COMIDA ${b.coste_comida} ORO ${b.coste_oro} MANA ${b.coste_magia}`
                        );
                    });
                    break;

                case 'build':
                    if (!cwd) {
                        throw new Error('BUILD solo puede ejecutarse dentro de una región.');
                    }
                    if (!arg) {
                        throw new Error('Uso: BUILD id');
                    }
                    const bres = await api('build', {
                        regionId: cwd,
                        buildingId: Number(arg),
                    });
                    line(bres.message);
                    break;

                default:
                    throw new Error('Comando no reconocido. Escribe HELP.');
            }
        } catch (e) {
            showError(e);
        }

        refreshPrompt();
    }

    function handleTab(reverse = false) {
        if (promptMode || !auth || cwd || !regions.length) {
            return;
        }

        if (!tabState) {
            const match = input.value.match(/^(\s*cd\s+)(.*)$/i);
            if (!match) {
                return;
            }
            const cmdPrefix = match[1];
            const query = formatDirName(match[2].trimStart());
            const matches = regions.filter(r =>
                formatDirName(r.nombre).startsWith(query)
            );
            if (!matches.length) {
                return;
            }
            tabState = {
                cmdPrefix,
                matches,
                index: reverse ? matches.length - 1 : 0,
            };
        } else {
            const step = reverse ? -1 : 1;
            const total = tabState.matches.length;
            tabState.index = (tabState.index + step + total) % total;
        }

        input.value = tabState.cmdPrefix + tabState.matches[tabState.index].nombre;
        input.setSelectionRange(input.value.length, input.value.length);
    }

    input.addEventListener('input', () => {
        tabState = null;
    });

    input.addEventListener('keydown', async e => {
        if (e.key === 'Tab') {
            e.preventDefault();
            handleTab(e.shiftKey);
            return;
        }

        if (e.key !== 'Shift') {
            tabState = null;
        }

        if (e.key === 'Enter') {
            const value = input.value;
            input.value = '';
            await execute(value);
            scrollToBottom();
        }
    });

    terminal.addEventListener('click', () => {
        if (!window.getSelection()?.toString()) {
            input.focus();
        }
    });

    welcome();

    if (window.VERIFY_TOKEN) {
        api('verify', { token: window.VERIFY_TOKEN })
            .then(r => {
                verified = true;
                line(r.message);
            })
            .catch(showError);
    }

    // Check whether a session is already present.
    api('me')
        .then(r => {
            auth = r.user;
            verified = !!r.user.verified;
            refreshPrompt();
            line(`Sesión: ${r.user.name}`);
            if (verified) {
                loadInit();
            } else {
                line('Cuenta pendiente de verificación. Usa VERIFY.');
            }
        })
        .catch(() => {});
})();
