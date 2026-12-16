// assets/js/login.js
// Envia el correo y la contraseña a la API (POST api/auth.php) en formato JSON.

const alerta = document.getElementById('alerta');

// pagina a la que se vuelve despues del login (ej. movil.html?codigo=... al escanear un QR).
// Solo se aceptan paginas .html del mismo sistema, para no redirigir a otro sitio.
const volver = new URLSearchParams(window.location.search).get('volver') || '';
const destino = /^[a-z_]+\.html(\?[\w=&%.-]*)?$/i.test(volver) ? volver : 'panel.html';

// si ya hay una sesion abierta, vamos directo al panel
fetch('api/auth.php')
    .then(res => { if (res.ok) window.location.href = destino; })
    .catch(() => {});

document.getElementById('formLogin').addEventListener('submit', async (e) => {
    e.preventDefault();
    alerta.classList.add('d-none');

    const btn = document.getElementById('btnEntrar');
    btn.disabled = true;

    try {
        const res = await fetch('api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                email: document.getElementById('email').value.trim(),
                password: document.getElementById('password').value
            })
        });
        const data = await res.json();

        if (res.ok) {
            // el mismo panel muestra distintas opciones segun el rol
            window.location.href = destino;
        } else {
            mostrarError(data.mensaje || 'No se pudo iniciar sesión');
        }
    } catch (error) {
        mostrarError('Error de conexión con el servidor');
    } finally {
        btn.disabled = false;
    }
});

function mostrarError(mensaje) {
    alerta.textContent = mensaje;
    alerta.classList.remove('d-none');
}
