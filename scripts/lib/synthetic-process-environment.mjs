// Keep OS/runtime necessities, never inherit workstation/provider credentials.
export function syntheticProcessEnvironment(source = process.env) {
    const allowed = new Set(['path', 'pathext', 'systemroot', 'windir', 'systemdrive', 'comspec',
        'userprofile', 'homedrive', 'homepath', 'temp', 'tmp', 'tmpdir', 'appdata', 'localappdata',
        'programfiles', 'programfiles(x86)', 'programw6432', 'number_of_processors', 'processor_architecture',
        'lang', 'lc_all', 'term', 'no_color', 'force_color', 'home']);
    return Object.fromEntries(Object.entries(source).filter(([name]) => allowed.has(name.toLowerCase())));
}
