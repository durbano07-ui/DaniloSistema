import Alpine from 'alpinejs';
import JsBarcode from 'jsbarcode';
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

window.Alpine = Alpine;
window.JsBarcode = JsBarcode;
window.Html5Qrcode = Html5Qrcode;
window.Html5QrcodeSupportedFormats = Html5QrcodeSupportedFormats;

// Sintetizador Web Audio API para feedback sonoro inmediato del escáner (sin archivos externos)
window.playScannerBeep = (type = 'success') => {
    try {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) return;
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.connect(gain);
        gain.connect(ctx.destination);

        if (type === 'success') {
            // Tono agudo y limpio típico de pistola Zebra / Honeywell (1800Hz)
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1800, ctx.currentTime);
            gain.gain.setValueAtTime(0.2, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
            osc.start(ctx.currentTime);
            osc.stop(ctx.currentTime + 0.12);
        } else if (type === 'error') {
            // Tono grave de error / rechazo (250Hz)
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(250, ctx.currentTime);
            gain.gain.setValueAtTime(0.3, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.28);
            osc.start(ctx.currentTime);
            osc.stop(ctx.currentTime + 0.28);
        }
    } catch (e) {
        // En navegadores con autoplay policy restringida antes de interacción
    }
};

/**
 * Imprime solo un elemento en formato de impresora térmica POS (rollo de 80 mm).
 * Se copia a un iframe aislado con los mismos estilos, sin menú ni encabezados de la página.
 * Sin altoPapel, la hoja se ajusta al largo del contenido; con altoPapel (mm) la hoja tiene ese largo fijo.
 */
window.imprimirPOS = (elemento, { anchoPapel = 80, altoPapel = null, margen = 3 } = {}) => {
    if (!elemento) {
        return;
    }

    const estilos = [...document.querySelectorAll('link[rel="stylesheet"], style')]
        .map((nodo) => nodo.outerHTML)
        .join('\n');

    const iframe = document.createElement('iframe');
    iframe.setAttribute('aria-hidden', 'true');
    iframe.style.cssText = `position:fixed;right:0;bottom:0;width:${anchoPapel}mm;height:0;border:0;visibility:hidden;`;
    document.body.appendChild(iframe);

    const doc = iframe.contentDocument;
    doc.open();
    doc.write(`<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">${estilos}
        <style>
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
            body { width: ${anchoPapel}mm; }
            #zona-pos { box-sizing: border-box; width: ${anchoPapel}mm; padding: ${margen}mm; }
            #zona-pos > * {
                width: 100% !important; max-width: none !important; margin: 0 !important;
                border: none !important; box-shadow: none !important; border-radius: 0 !important;
            }
            #zona-pos, #zona-pos * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        </style></head>
        <body><div id="zona-pos">${elemento.outerHTML}</div></body></html>`);
    doc.close();

    const quitar = () => setTimeout(() => iframe.remove(), 500);

    const imprimir = async () => {
        try {
            await Promise.race([doc.fonts?.ready, new Promise((r) => setTimeout(r, 1500))]);
            await Promise.all([...doc.images].map((img) => (img.complete ? null : new Promise((r) => {
                img.onload = img.onerror = r;
            }))));

            // Largo de la hoja: fijo si se indicó, si no el alto real del ticket (px → mm a 96 dpi)
            const altoMm = altoPapel ?? Math.ceil((doc.getElementById('zona-pos').scrollHeight * 25.4) / 96) + 2;
            const pagina = doc.createElement('style');
            pagina.textContent = `@page { size: ${anchoPapel}mm ${altoMm}mm; margin: 0; }`;
            doc.head.appendChild(pagina);

            iframe.contentWindow.addEventListener('afterprint', quitar, { once: true });
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        } finally {
            setTimeout(() => iframe.isConnected && iframe.remove(), 60000);
        }
    };

    // Espera a que carguen las hojas de estilo copiadas antes de medir e imprimir
    const enlaces = [...doc.querySelectorAll('link[rel="stylesheet"]')];
    Promise.all(enlaces.map((link) => (link.sheet ? null : new Promise((r) => {
        link.onload = link.onerror = r;
    })))).then(imprimir);
};

// Tablas responsivas: copia el nombre de cada columna a sus celdas para mostrarlas como tarjetas en móvil
const etiquetarTablas = () => {
    document.querySelectorAll('table.tabla-responsiva').forEach((tabla) => {
        const encabezados = [...tabla.querySelectorAll(':scope > thead > tr:first-child > th')].map((th) =>
            th.querySelector('.sr-only') ? '' : th.textContent.trim().replace(/\s+/g, ' ')
        );

        tabla.querySelectorAll(':scope > tbody > tr').forEach((fila) => {
            const celdas = [...fila.children].filter((c) => c.tagName === 'TD' || c.tagName === 'TH');
            if (celdas.length === 1 && celdas[0].colSpan > 1) {
                fila.classList.add('fila-completa');
                return;
            }

            let columna = 0;
            celdas.forEach((celda) => {
                const nombre = encabezados[columna] ?? '';
                if (!celda.hasAttribute('data-label')) {
                    celda.setAttribute('data-label', nombre);
                }
                if (nombre === '' || /^(acci[oó]n(es)?|quitar|anular|eliminar)$/i.test(nombre)) {
                    celda.classList.add('celda-acciones');
                }
                columna += celda.colSpan || 1;
            });
        });
    });
};

// Vuelve a etiquetar cuando Alpine agrega filas (pedidos por escáner, actas con factura)
let etiquetadoPendiente = false;
new MutationObserver(() => {
    if (etiquetadoPendiente) {
        return;
    }
    etiquetadoPendiente = true;
    requestAnimationFrame(() => {
        etiquetadoPendiente = false;
        etiquetarTablas();
    });
}).observe(document.documentElement, { childList: true, subtree: true });

document.addEventListener('DOMContentLoaded', etiquetarTablas);

Alpine.start();
