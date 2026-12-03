# Sale Restriction Pro for WooCommerce (v2.0 - Motor de Reglas Centralizado)

**Sale Restriction Pro** es el plugin profesional para WooCommerce que centraliza el control de venta internacional mediante un **Motor de Reglas Centralizado** con detección inteligente de conflictos, visibilidad de catálogo por país, pasarelas de pago y límites físicos (peso y volumen).

---

## 🚀 Novedades de la Versión 2.0 (Motor de Reglas Centralizado)

### 1. 📋 Gestión Centralizada Basada en Reglas
En lugar de tener que editar decenas de categorías y cientos de productos de forma manual y dispersa:
* Todo se gestiona desde el menú principal **Restricciones Venta > Reglas de Restricción**.
* Puedes crear reglas independientes con nombre propio (ej: *"Restricción en Portugal e Italia"*, *"Catálogo Exclusivo Europa"*).
* Cada regla te permite definir:
  1. **Países afectados**: Selección múltiple de países.
  2. **Comportamiento**: *Bloquear en estos países* o *Permitir solo en estos países*.
  3. **Efecto visual**: Ocultar producto completo / Ocultar precio y botón / Bloqueo solo en checkout.
  4. **A qué aplica**:
     - Por **Categorías de producto** (`product_cat`).
     - Por **Marcas** (`pwb-brand`, `product_brand`, etc.).
     - Por **Etiquetas de producto** (`product_tag`).
     - Por **Productos individuales**.
     - O a **todo el catálogo** si no se seleccionan filtros.
  5. **🛡️ Excepciones dentro de la regla**: Posibilidad de excluir productos específicos de la restricción (ej: bloquear una categoría entera pero permitir 1 producto concreto).
  6. **⚖️ Límites físicos opcionales para esos países**: Peso máx y volumen máx acumulado en carrito.

### 2. 🧠 Detector Inteligente Anti-Conflictos
* El sistema comprueba en tiempo real si dos reglas activas afectan a los mismos países y a los mismos productos con comportamientos contradictorios (por ejemplo, una regla permitiendo y otra bloqueando el mismo producto en el mismo país).
* En el listado de reglas y en el formulario de edición te muestra un aviso visual inmediato con el detalle exacto del conflicto.

### 3. 🌍 Explorador de Catálogo por País
* Selecciona cualquier país del mundo para ver al instante:
  * Qué reglas activas le aplican.
  * Estadísticas de productos disponibles vs restringidos.
  * Tabla con miniatura, nombre, regla determinante y estado exacto en ese país.

### 4. 💳 Restricción de Pasarelas de Pago por País
* Oculta pasarelas (Stripe, PayPal, Contra Reembolso / COD...) según el país del cliente.

### 5. ⚖️ Control de Límites Físicos (Peso y Volumen)
* Bloquea pedidos que excedan el peso o volumen cúbico máximo configurado para el país del carrito.
