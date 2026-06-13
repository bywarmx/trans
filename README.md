# 🚀 Download Manager Pro

**Download Manager Pro** es un gestor de descargas web asíncrono y de alto rendimiento desarrollado en **PHP, HTML5, Bootstrap 5 y jQuery**. Está diseñado para realizar descargas concurrentes masivas a través de una interfaz web moderna, limpia y responsive, ideal para servidores privados, VPS o sistemas locales (como Zorin OS, Ubuntu o Debian).

El sistema detecta automáticamente la mejor herramienta de descarga disponible en tu servidor (`aria2c`, `axel` o `wget`) y la utiliza para acelerar la descarga dividiendo el archivo en múltiples conexiones paralelas.

---

## 💾 INSTALACIÓN DEL PROYECTO MEDIANTE GIT (Método Principal)

Para instalar, configurar y mantener actualizado este script de forma óptima en tu servidor, el método recomendado es utilizar **Git**.

### Paso 1: Instalar Git en tu Servidor / Sistema Operativo
Si aún no tienes la herramienta Git instalada en tu sistema, ejecute el comando correspondiente a tu distribución:

*   **En Debian / Ubuntu / Zorin OS / Linux Mint:**
    ```bash
    sudo apt update
    sudo apt install -y git
    ```
*   **En CentOS / RHEL / Rocky Linux / AlmaLinux:**
    ```bash
    sudo dnf install -y git
    ```
*   **En Fedora:**
    ```bash
    sudo dnf install -y git
    ```
*   **En Arch Linux:**
    ```bash
    sudo pacman -S git
    ```

---

### Paso 2: Clonar el Repositorio usando Git
Una vez instalado Git, navega a la carpeta pública de tu servidor web (normalmente `/var/www/html`) y clona este repositorio en un directorio llamado `trans`:

```bash
# 1. Navegar al directorio del servidor web
cd /var/www/html

# 2. Clonar el repositorio desde GitHub
sudo git clone https://github.com/bywarmx/trans.git
```

*Nota: Esto creará automáticamente una carpeta llamada `trans` (`/var/www/html/trans`) con todo el código del gestor de descargas.*

---

### Paso 3: Cómo Actualizar el Script en el Futuro usando Git
Si en el futuro se suben mejoras, correcciones o actualizaciones a tu GitHub, puedes actualizar tu instalación local de forma inmediata ejecutando los siguientes comandos:

```bash
# 1. Navegar a la carpeta del proyecto
cd /var/www/html/trans

# 2. Traer los últimos cambios desde GitHub
sudo git pull origin main
```

---

## 🛠️ Instalación de Dependencias del Servidor

Para que el gestor de descargas funcione correctamente, debes instalar el servidor web Apache, PHP, y los motores de descargas paralelos/descompresión.

### 1. Servidor Web y PHP (Debian/Ubuntu/Zorin OS)
Instala Apache y los módulos necesarios de PHP (especialmente `php-curl` para leer tamaños de archivos remotos):
```bash
sudo apt install -y apache2 php libapache2-mod-php php-curl
```

### 2. Motores de Descarga Acelerada (Crítico)
El script requiere de las siguientes herramientas de consola para realizar las descargas de alta velocidad:
```bash
sudo apt install -y aria2 axel wget curl
```

### 3. Herramientas de Descompresión Automática
Para que el gestor pueda extraer automáticamente archivos comprimidos al finalizar:
```bash
sudo apt install -y unzip unrar-free p7zip-full
```

---

## 📂 Configuración de Permisos (Crítico)

El script PHP necesita permisos de escritura en la carpeta del proyecto para crear la carpeta de descargas (`File/`), archivos `.info` temporales de seguimiento y el archivo de metadatos `.expiry.json`.

**Opción 1: Configuración Segura de Producción (Recomendada)**
Asigna la propiedad de la carpeta al usuario del servidor web Apache (`www-data`):
```bash
sudo chown -R www-data:www-data /var/www/html/trans
sudo chmod -R 755 /var/www/html/trans
```

**Opción 2: Permisos Totales (Para entornos locales o pruebas)**
Si estás experimentando problemas de permisos en tu entorno, puedes otorgar permisos totales escribiendo:
```bash
sudo chmod -R 777 /var/www/html/trans
```

---

## ⚙️ Configuración del Servidor Web (Opcional)

Si utilizas **Apache**, asegúrate de que el módulo PHP esté habilitado y reinicia el servicio para aplicar los cambios:
```bash
sudo a2enmod php*
sudo systemctl restart apache2
```

Si prefieres usar **Nginx**, recuerda configurar tu bloque `server` para pasar las peticiones `.php` a tu socket de `php-fpm`.

---

## 🖥️ Flujo de Uso de la Interfaz Web

1. Abre tu navegador web y entra a: `http://localhost/trans/` (o la dirección IP de tu servidor: `http://tu-ip-servidor/trans/`).
2. Pega una o varias URLs de descarga directa (una por línea) en el cuadro de texto.
3. Activa "Descomprimir al finalizar" e ingresa una contraseña si los archivos la requieren.
4. Define el tiempo de expiración del archivo en el servidor.
5. Haz clic en **Iniciar descarga de la cola**. El sistema procesará cada descarga de forma asíncrona en segundo plano usando Aria2c o Axel.

---

## 📄 Licencia

Este proyecto es de código abierto y está libre para su uso y modificación. Desarrollado y optimizado por [bywarrior](https://github.com/bywarmx).

