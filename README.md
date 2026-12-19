# lbcdev/filament-opening-hours

🚧 **Pre-1.0** · PHP ^8.2 · Laravel 12 y 13 · Filament 4 y 5 · MIT

Editor semanal, excepciones por fecha y estado de apertura para recursos de Filament. Forma parte de la suite de horarios de LBCDev. `lbcdev/schedule-core` valida las franjas y calcula la apertura. `lbcdev/laravel-opening-hours` guarda la semana y las excepciones mediante relaciones polimórficas de Eloquent. Este paquete añade la interfaz en español e inglés.

## Instalación

Cuando se publique la versión 0.1.0, ejecuta en la aplicación que ya usa Filament

```bash
composer require lbcdev/filament-opening-hours:^0.1
php artisan migrate
```

Si algún paquete de la suite aún no está en Packagist, registra su repositorio VCS en el Composer de la aplicación. Composer solo consulta los repositorios del proyecto raíz. Los repositorios de la suite están en [LBCDev-Libs](https://github.com/LBCDev-Libs). Para probar una copia local sin etiqueta puedes usar un repositorio Composer de tipo `path` y la restricción `@dev`.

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

La carga anticipada de **ambas relaciones** evita consultas N+1 al evaluar el estado de cada fila. La insignia muestra «Sin horario» cuando la semana está vacía. La ficha combina el resumen semanal con el resultado de `isOpenNow()`, que respeta la excepción de la fecha local y la política `opening-hours.when_no_schedule` (por defecto, abierto). Por eso una semana con los siete días cerrados puede mostrar «Sin horario · Abierto ahora». Configura esa política como `closed` si la ausencia de horario debe impedir la apertura.

El editor muestra una fila compacta por día o excepción. Si ya hay horario, la sección se inicia colapsada con el resumen semanal. Usa `OpeningHoursSection::make(collapsed: false)` para abrirla siempre o `true` para colapsarla.

### Campos independientes

```php
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningExceptionsField;
use LBCDev\FilamentOpeningHours\Forms\Components\WeeklyScheduleField;

$schema->components([
    WeeklyScheduleField::make('weekly_schedule'),
    OpeningExceptionsField::make('opening_exceptions'),
]);
```

Los nombres son rutas de estado del formulario. No hace falta añadir columnas ni atributos rellenables al modelo. Al editar, Filament guarda las relaciones al obtener el estado validado. Al crear, las páginas estándar del Resource las guardan después de insertar el propietario. Si implementas tu propio componente Livewire, vincula el formulario a la clase al crear y a la instancia al editar. En la creación usa este orden

```php
$venue = Venue::create($this->form->getState());
$this->form->model($venue)->saveRelationships();
```

### Edición y validación

- La semana usa los días ISO del 1 (lunes) al 7 (domingo). Cada día tiene un `type` (`closed`, `all_day` o `custom`) y una lista `ranges` de pares como `[['09:00', '14:00'], ['17:00', '20:00']]`. El editor convierte las claves internas de los repetidores de Filament en listas para el núcleo.
- Copiar un día sustituye los destinos elegidos en el formulario. Los cambios se guardan al enviar. Al salir del modo «Franjas» se vacían las franjas de ese día.
- El selector nativo representa las 24:00 con **00:00 en Hasta**. Para abrir de 22:00 a 02:00, introduce 22:00–00:00 y 00:00–02:00 en el día siguiente. El núcleo rechaza solapes, franjas invertidas y días personalizados vacíos.
- Cada excepción sustituye el día completo en la zona horaria del modelo. Solo se permite una por fecha. Guardar la lista sincroniza todas las fechas del propietario, incluida la eliminación de las que hayas quitado. Usa el campo con la lista completa.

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
