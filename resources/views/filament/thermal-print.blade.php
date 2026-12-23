<button
    type="button"
    data-thermal-connect
    style="position:fixed;bottom:16px;right:16px;z-index:50;padding:10px 16px;border-radius:9999px;background:#1f2937;color:#fff;font-size:14px;box-shadow:0 4px 12px rgba(0,0,0,.2);cursor:pointer;border:0;"
>Sambungkan Printer</button>

<div
    id="thermal-toast"
    style="position:fixed;bottom:72px;right:16px;z-index:50;max-width:320px;padding:10px 14px;border-radius:8px;color:#fff;font-size:14px;display:none;box-shadow:0 4px 12px rgba(0,0,0,.2);"
></div>

@php
    $thermal = [
        'prefix' => config('thermal.name_prefix'),
        'services' => config('thermal.services'),
        'chunk' => config('thermal.chunk_size'),
        'delay' => config('thermal.chunk_delay_ms'),
    ];
@endphp

<script>
    (() => {
        const cfg = @json($thermal);

        const state = window.__thermal ??= { device: null, chr: null, queue: Promise.resolve(), bound: false };

        const toast = (message, kind = 'success') => {
            const el = document.getElementById('thermal-toast');
            if (!el) return;
            el.textContent = message;
            el.style.background = kind === 'error' ? '#be123c' : '#15803d';
            el.style.display = 'block';
            clearTimeout(el._timer);
            el._timer = setTimeout(() => (el.style.display = 'none'), 4000);
        };

        const refreshButton = () => {
            document.querySelectorAll('[data-thermal-connect]').forEach((btn) => {
                const connected = !!(state.chr && state.device?.gatt?.connected);
                btn.textContent = connected ? `Printer: ${state.device.name}` : 'Sambungkan Printer';
            });
        };

        const connectPrinter = async (pick) => {
            if (!navigator.bluetooth) {
                throw new Error('Browser tidak mendukung Web Bluetooth (pakai Chrome Android lewat HTTPS).');
            }

            let device;

            if (pick) {
                device = await navigator.bluetooth.requestDevice({
                    filters: [{ namePrefix: cfg.prefix }],
                    optionalServices: cfg.services,
                });
            } else {
                device = (await navigator.bluetooth.getDevices()).find((d) => d.name?.startsWith(cfg.prefix));

                if (!device) {
                    throw new Error('NO_DEVICE');
                }
            }

            const server = await device.gatt.connect();
            let chr = null;

            for (const service of cfg.services) {
                try {
                    const svc = await server.getPrimaryService(service);
                    const characteristics = await svc.getCharacteristics();
                    const writable = characteristics.find((c) => c.properties.writeWithoutResponse)
                        ?? characteristics.find((c) => c.properties.write);

                    if (writable) {
                        chr = writable;
                        break;
                    }
                } catch (_) {}
            }

            if (!chr) {
                throw new Error('Characteristic tulis tidak ditemukan.');
            }

            device.addEventListener('gattserverdisconnected', () => {
                state.chr = null;
                refreshButton();
            });

            state.device = device;
            state.chr = chr;
            refreshButton();
        };

        const writeBytes = async (bytes) => {
            const chr = state.chr;

            for (let i = 0; i < bytes.length; i += cfg.chunk) {
                const part = bytes.slice(i, i + cfg.chunk);

                if (chr.properties.writeWithoutResponse) {
                    await chr.writeValueWithoutResponse(part);
                } else {
                    await chr.writeValue(part);
                }

                await new Promise((resolve) => setTimeout(resolve, cfg.delay));
            }
        };

        const print = (data, silent) => {
            state.queue = state.queue.then(async () => {
                try {
                    if (!state.chr || !state.device?.gatt?.connected) {
                        await connectPrinter(false);
                    }

                    await writeBytes(Uint8Array.from(atob(data), (c) => c.charCodeAt(0)));
                    toast('Nota dikirim ke printer.');
                } catch (error) {
                    if (error.message === 'NO_DEVICE') {
                        if (!silent) {
                            toast('Printer belum disambungkan. Tekan "Sambungkan Printer" dulu.', 'error');
                        }

                        return;
                    }

                    toast(`Gagal cetak: ${error.message}`, 'error');
                    refreshButton();
                }
            });
        };

        if (!state.bound) {
            state.bound = true;

            window.addEventListener('print-escpos', (event) => {
                print(event.detail.data, !!event.detail.silent);
            });

            document.addEventListener('click', (event) => {
                if (!event.target.closest('[data-thermal-connect]')) return;

                connectPrinter(true)
                    .then(() => toast(`Printer tersambung: ${state.device.name}`))
                    .catch((error) => toast(`Gagal menyambung: ${error.message}`, 'error'));
            });
        }

        refreshButton();
    })();
</script>
