(() => {
    const base = new URL('ph/', document.currentScript.src).href;
    const cache = {};

    const load = (code) => {
        cache[code] ??= fetch(base + code + '.json').then((response) => response.json());
        return cache[code];
    };

    const fill = (select, names, placeholder) => {
        select.replaceChildren(new Option(placeholder, ''));
        names.forEach((name) => select.add(new Option(name, name)));
    };

    document.querySelectorAll('[data-ph-address]').forEach((group) => {
        const province = group.querySelector('[data-ph="province"]');
        const city = group.querySelector('[data-ph="city"]');
        const barangay = group.querySelector('[data-ph="barangay"]');

        const provinceData = () => {
            const code = province.selectedOptions[0]?.dataset.code;
            return code ? load(code) : Promise.resolve({ cities: [] });
        };

        province.addEventListener('change', async () => {
            fill(city, [], 'Loading…');
            fill(barangay, [], 'Select barangay');
            const data = await provinceData();
            fill(city, data.cities.map((c) => c.name), 'Select municipality / city');
        });

        city.addEventListener('change', async () => {
            const data = await provinceData();
            const match = data.cities.find((c) => c.name === city.value);
            fill(barangay, match ? match.barangays : [], 'Select barangay');
        });
    });

    document.querySelectorAll('[data-same-as]').forEach((checkbox) => {
        const target = document.getElementById(checkbox.dataset.sameAs);
        const sync = () => {
            target.hidden = checkbox.checked;
            target.querySelectorAll('input, select').forEach((field) => { field.disabled = checkbox.checked; });
        };
        checkbox.addEventListener('change', sync);
        sync();
    });

    document.querySelectorAll('[data-show-when]').forEach((section) => {
        const [name, value] = section.dataset.showWhen.split('=');
        const controls = document.querySelectorAll('[name="' + name + '"]');
        const sync = () => {
            const control = [...controls].find((c) => c.type !== 'hidden' && (c.type !== 'radio' || c.checked));
            const active = control && (control.type === 'checkbox' ? control.checked : control.value === value);
            section.hidden = !active;
            section.querySelectorAll('input, select').forEach((field) => { field.disabled = !active; });
        };
        controls.forEach((c) => c.addEventListener('change', sync));
        sync();
    });
})();