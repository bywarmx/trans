# 🚀 Download Manager Pro

**Download Manager Pro** es un gestor de descargas web asíncrono y de alto rendimiento desarrollado en **PHP, HTML5, Bootstrap 5 y jQuery**. Está diseñado para realizar descargas concurrentes masivas a través de una interfaz web moderna, limpia y responsive, ideal para servidores privados, VPS o sistemas locales (como Zorin OS, Ubuntu o Debian).

El sistema detecta automáticamente la mejor herramienta de descarga disponible en tu servidor (`aria2c`, `axel` o `wget`) y la utiliza para acelerar la descarga dividiendo el archivo en múltiples conexiones paralelas.

---

## ✨ Características Principales

*   **Descargas Ultra-Rápidas (Turbo Mode):**
    *   **Aria2c:** Descarga usando hasta **16 conexiones paralelas** por archivo.
    *   **Axel:** Descarga usando hasta **10 conexiones paralelas** por archivo.
    *   **Wget Optimizado:** Descarga estable con reintentos automáticos e infinitos si es necesario.
*   **Gestión en Cola:** Permite ingresar múltiples URLs (una por línea) en el panel web para procesarlas de forma secuencial y automática.
*   **Descompresión Automática posterior:** Soporta descompresión automática al terminar la descarga para formatos `.zip`, `.rar`, `.7z`, `.tar`, `.gz`, `.bz2`, `.xz`. Permite incluso especificar una contraseña para los archivos protegidos.
*   **Gestor de Archivos Integrado:**
    *   Visualización interactiva de los archivos descargados.
    *   Exploración del contenido de carpetas extraídas directamente desde la interfaz.
    *   Botón de descarga local de los archivos terminados.
    *   Función de eliminación de archivos y directorios con confirmación.
*   **Soporte de Cookies:** Pega tus cookies de sesión para poder descargar archivos que requieren autenticación.
*   **Tiempo de Vida Programable (Auto-Limpieza):** Configura cuánto tiempo permanecerá un archivo en el servidor antes de ser eliminado automáticamente (en minutos, horas o días), ayudando a no saturar el almacenamiento del disco.
*   **Interfaz Responsive Premium:** Tema oscuro elegante con barras de progreso detalladas en tiempo real (velocidad, tamaño, porcentaje e indicador de cola).

---

## 🛠️ Guía Completa de Instalación (Paso a Paso)

Esta guía asume que estás utilizando un sistema basado en Debian/Ubuntu (como Ubuntu Server, Zorin OS, etc.).

### Paso 1: Actualizar el Sistema
Antes de comenzar, asegúrate de que tu lista de paquetes esté al día:
```bash
sudo apt update && sudo apt upgrade -y
```

### Paso 2: Instalar Git y Dependencias de Descarga
Instalaremos `git` para la gestión de código y control de versiones, junto a los descargadores acelerados:
```bash
sudo apt install -y git aria2 axel wget curl
```

### Paso 3: Instalar el Servidor Web (Apache) y PHP
Instala Apache y PHP junto al módulo curl de PHP necesario para resolver los tamaños de los archivos remotos:
```bash
sudo apt install -y apache2 php libapache2-mod-php php-curl
```

### Paso 4: Instalar Herramientas de Descompresión
Para que el gestor pueda extraer los archivos automáticamente al terminar las descargas:
```bash
sudo apt install -y unzip unrar-free p7zip-full
```
*(Nota: Si deseas soporte completo para archivos RAR propietarios protegidos, puedes instalar el paquete `unrar` no libre si está habilitado en tus repositorios).*

---

## 📂 Configuración del Proyecto y Permisos

### 1. Clonar o Colocar los Archivos
Puedes clonar este repositorio directamente en la carpeta pública del servidor web (por ejemplo, en `/var/www/html/trans`):
```bash
cd /var/www/html
sudo git clone https://github.com/bywarmx/trans.git
```

### 2. Configuración de Permisos (Crítico)
El script PHP necesita escribir en el directorio `/var/www/html/trans` para guardar los archivos descargados en la carpeta `File/`, registrar el progreso en archivos `.info` y los metadatos de expiración en `.expiry.json`.

**Opción Recomendada y Segura (Asignar propiedad al servidor web):**
Asigna la propiedad de la carpeta al usuario del servidor web Apache (`www-data`):
```bash
sudo chown -R www-data:www-data /var/www/html/trans
sudo chmod -R 755 /var/www/html/trans
```

**Opción Rápida (Permisos de lectura/escritura total):**
Si estás experimentando problemas de permisos en tu entorno local o de desarrollo, puedes otorgar permisos totales (equivalente al comando original de tu configuración):
```bash
sudo chmod -R 777 /var/www/html/trans
```

---

## ⚙️ Configuración del Servidor Web (Opcional)

Si utilizas **Apache**, asegúrate de que el módulo PHP esté habilitado y reinicia el servicio:
```bash
sudo a2enmod php*
sudo systemctl restart apache2
```

Si decides utilizar **Nginx**, recuerda instalar `php-fpm` y configurar correctamente tu bloque `server` para pasar los archivos `.php` al socket FPM.

---

## 🖥️ Captura del Flujo de Trabajo

1. Accede a tu navegador a la dirección: `http://tu-ip-o-dominio/trans/`
2. Pega una o varias URLs de descarga directa en el cuadro de texto.
3. Activa "Descomprimir al finalizar" si son archivos comprimidos.
4. Define el tiempo de expiración del archivo.
5. Haz clic en **Iniciar descarga de la cola**. El sistema se encargará del resto en segundo plano.

---

## 📄 Licencia

Este proyecto es de código abierto y está libre para su uso y modificación. Desarrollado y optimizado por [bywarrior](https://github.com/bywarmx).
