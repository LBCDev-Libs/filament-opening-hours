# lbcdev/filament-opening-hours

🚧 **Pre-1.0** · PHP ^8.2 · Laravel 12 y 13 · Filament 4 y 5 · MIT

Editor semanal, temporadas, calendario anual, excepciones por día o rango y estado de apertura para recursos de Filament. Forma parte de la suite de horarios de LBCDev. `lbcdev/schedule-core` valida las franjas y calcula la apertura. `lbcdev/laravel-opening-hours` guarda la semana, las excepciones y las temporadas mediante relaciones polimórficas de Eloquent. Este paquete añade la interfaz en español e inglés.

## Instalación

Ejecuta en la aplicación que ya usa Filament

```bash
composer require lbcdev/filament-opening-hours
php artisan migrate
```

Los paquetes de la suite están en [Packagist](https://packagist.org/packages/lbcdev/) y su código en [LBCDev-Libs](https://github.com/LBCDev-Libs). Para probar una copia local sin etiqueta puedes usar un repositorio Composer de tipo `path` y la restricción `@dev`.

Laravel descubre los proveedores automáticamente. Las migraciones pertenecen a `laravel-opening-hours`. Añade el trait al modelo que será propietario del horario.

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LBCDev\OpeningHours\Concerns\HasOpeningHours;

class Venue extends Model
{
    use HasOpeningHours;
}
```

El plugin de panel es opcional. Puedes registrarlo con `$panel->plugin(\LBCDev\FilamentOpeningHours\FilamentOpeningHoursPlugin::make())`. Para adaptar los textos del editor, ejecuta `php artisan vendor:publish --tag=filament-opening-hours-translations`. El resumen semanal usa las traducciones del paquete Eloquent, disponibles con el tag `opening-hours-translations`.

## Formulario, listado y ficha

En el Resource de Venue, incorpora estos métodos y combina los componentes con los campos y columnas que ya tengas.

```php
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use LBCDev\FilamentOpeningHours\Infolists\Components\OpeningHoursSummaryEntry;
use LBCDev\FilamentOpeningHours\Schemas\OpeningHoursSection;
use LBCDev\FilamentOpeningHours\Tables\Columns\OpenNowColumn;

public static function form(Schema $schema): Schema
{
    return $schema->components([
        OpeningHoursSection::make(),
    ]);
}

public static function table(Table $table): Table
{
    return $table
        ->modifyQueryUsing(fn (Builder $query) => $query->with([
            'openingHours',
            'openingHourExceptions',
            'openingHourPeriods',
        ]))
        ->columns([
            OpenNowColumn::make('open_now'),
        ]);
}

public static function infolist(Schema $schema): Schema
{
    return $schema->components([
        OpeningHoursSummaryEntry::make('summary'),
    ]);
}
```

La carga anticipada de **las tres relaciones** evita consultas N+1 al evaluar el estado de cada fila. La insignia muestra «Sin horario» cuando la semana está vacía. La ficha combina el resumen semanal con el resultado de `isOpenNow()`, que respeta la excepción de la fecha local y la política `opening-hours.when_no_schedule` (por defecto, abierto). La política solo se aplica cuando no hay aperturas en todo el horario ni reglas explícitas para ese día. La insignia sigue describiendo como «Sin horario» una semana base vacía. Configura esa política como `closed` si la ausencia de horario debe impedir la apertura.

El editor muestra una fila compacta por día o excepción. Si ya hay horario, la sección se inicia colapsada con el resumen semanal. Usa `OpeningHoursSection::make(collapsed: false)` para abrirla siempre o `true` para colapsarla.

### Planificación por temporada

La versión 0.3 requiere `laravel-opening-hours` y `schedule-core` 0.2. Al actualizar, aplica las migraciones de Laravel para añadir `end_date` y la tabla de temporadas. Revisa también las traducciones publicadas.

La sección tiene cuatro pestañas. Usa `OpeningHoursSection::make(calendar: false)` o `OpeningHoursSection::make(periods: false)` para omitirlas por separado. Puedes combinar las dos opciones con `collapsed`. Omitir el editor de temporadas conserva las existentes y el calendario las sigue teniendo en cuenta.

**Captura descrita · Semana y Excepciones.** Bajo el resumen aparecen las cuatro pestañas. Semana muestra siete filas con el tipo, las franjas y el menú de copia. En Excepciones cada fila incluye fecha, Hasta opcional, tipo, franjas, motivo y botón de borrado.

**Captura descrita · Temporadas.** Cada bloque se puede plegar por nombre. Elige Concreta para usar dos fechas completas o Anual para introducir mes y día en formato `MM-DD`. Por ejemplo, `12-15` a `01-10` cruza el cambio de año. «Copiar la semana general» reemplaza los siete días de la temporada con una copia editable del formulario. También puedes empezar con los siete días cerrados. No se admiten solapes del mismo tipo.

**Captura descrita · Calendario.** Las flechas cambian de año y Hoy vuelve al año actual. Los doce meses empiezan en lunes y hoy lleva un contorno. El verde indica apertura general, el gris cierre semanal, el rojo cierre excepcional, el ámbar horario especial o 24 h y el azul temporada, incluso en los días de cierre de esa temporada. Cada botón indica fecha, origen y horario. Se muestra el día al que pertenece la franja, sin sumar la noche anterior.

Pulsa un día para editar su excepción puntual. Arrastra entre dos fechas para crear o editar ese intervalo exacto. También puedes indicar «Hasta» desde el teclado o el móvil. Para cambiar un rango existente, selecciona sus dos extremos o abre Excepciones. «Aplicar» y «Quitar excepción» solo modifican el formulario. Guarda el recurso para persistir los cambios. Si hay filas incompletas, el calendario muestra el error hasta que las completes.

El núcleo decide qué regla se aplica. Gana la excepción puntual, seguida del rango más corto, la temporada concreta, la anual y la semana general. Así puedes abrir un día durante un cierre por vacaciones.

### Campos independientes

```php
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningCalendarField;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningExceptionsField;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningPeriodsField;
use LBCDev\FilamentOpeningHours\Forms\Components\WeeklyScheduleField;

$schema->components([
    WeeklyScheduleField::make('weekly_schedule'),
    OpeningExceptionsField::make('opening_exceptions'),
    OpeningPeriodsField::make('opening_periods'),
    OpeningCalendarField::make('opening_calendar'),
]);
```

Puedes montar cada campo por separado. El calendario usa los valores del registro para los editores ausentes. Sin el campo de excepciones funciona en modo de consulta. Si renombras los editores, usa `OpeningCalendarField::make('vista')->fields(week: 'base', exceptions: 'cambios', periods: 'temporadas')` y `OpeningPeriodsField::make('temporadas')->weekField('base')` al mismo nivel. El botón de copia aparece cuando está la semana general.

Los nombres son rutas de estado del formulario. No hace falta añadir columnas ni atributos rellenables al modelo. Al editar, Filament guarda las relaciones al obtener el estado validado. Al crear, las páginas estándar del Resource las guardan después de insertar el propietario. Si implementas tu propio componente Livewire, vincula el formulario a la clase al crear y a la instancia al editar. En la creación usa este orden

```php
$venue = Venue::create($this->form->getState());
$this->form->model($venue)->saveRelationships();
```

En un componente Livewire propio con acciones, implementa `HasActions`, usa `InteractsWithActions` y monta `<x-filament-actions::modals />` una vez en la vista si tu página aún no lo incluye.

### Edición y validación

- La semana usa los días ISO del 1 (lunes) al 7 (domingo). Cada día tiene un `type` (`closed`, `all_day` o `custom`) y una lista `ranges` de pares como `[['09:00', '14:00'], ['17:00', '20:00']]`. El editor convierte las claves internas de los repetidores de Filament en listas para el núcleo.
- Copiar un día sustituye los destinos elegidos en el formulario. Los cambios se guardan al enviar. Al salir del modo «Franjas» se vacían las franjas de ese día.
- El selector nativo representa las 24:00 con **00:00 en Hasta**. Para abrir de 22:00 a 02:00, introduce 22:00–02:00 en el día de apertura. El núcleo rechaza solapes, incluso con el día siguiente, horas iguales y días personalizados vacíos.
- Cada excepción sustituye el día completo en la zona horaria del modelo. Ambos extremos se incluyen, con un máximo de 366 días. Se rechazan intervalos duplicados y solapes de igual duración. Guardar la lista sincroniza todas las fechas del propietario, incluida la eliminación de las que hayas quitado. Usa el campo con la lista completa.

## Desarrollo y compatibilidad

```bash
composer install
vendor/bin/phpunit
vendor/bin/pint --test
```

La suite usa Testbench, Livewire y SQLite en memoria. La [matriz de CI](.github/workflows/tests.yml) define diez combinaciones. Aún no hay ejecuciones confirmadas para esta versión.

| Laravel | Testbench | PHP | Filament | Verificación CI |
| --- | --- | --- | --- | --- |
| 12 | ^10 | 8.2, 8.3, 8.4 | 4 y 5 | Pendiente |
| 13 | ^11 | 8.3, 8.4 | 4 y 5 | Pendiente |

Laravel 13 y PHPUnit 12 requieren PHP ≥8.3. En PHP 8.2 Composer puede resolver PHPUnit 11.5. El trabajo de estilo usa PHP 8.4 y el preset Laravel de Pint.
