<?php

namespace Modules\Warehouse\Filament\Resources;

use App\Models\Tenants\Profile;
use App\Models\Tenants\Setting;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Lakasir\LakasirModule\Abstracts\ModuleResource;
use Modules\Warehouse\Filament\Resources\RawMaterialResource\Pages;
use Modules\Warehouse\Models\ProductionRecipeItem;
use Modules\Warehouse\Models\RawMaterial;
use Modules\Warehouse\Support\Money;

class RawMaterialResource extends ModuleResource
{
    protected static ?string $model = RawMaterial::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function getLabel(): ?string
    {
        return __('Warehouse::app.raw_material.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('Warehouse::app.raw_material.title');
    }

    /**
     * Derive the base-unit figures from the purchase, mirroring the
     * `base_qty = input_qty * factor` and `price_per_base_unit = harga_total / base_qty`
     * columns of a recipe sheet.
     */
    private static function syncBasePricing(Get $get, Set $set): void
    {
        $factor = RawMaterial::unitFactor($get('input_unit'));
        // Both fields may still be money-masked strings while typing.
        $inputQty = Money::toFloat($get('input_qty'));
        $hargaTotal = Money::toFloat($get('harga_total'));

        if ($inputQty <= 0) {
            $set('base_qty', null);
            $set('base_unit', null);
            $set('price_per_base_unit', null);

            return;
        }

        $override = Money::toFloat($get('base_quantity_override'));
        $baseQty = $override > 0
            ? $override
            : ($factor !== null ? $inputQty * $factor : null);

        if ($baseQty === null) {
            $set('base_qty', null);
            $set('base_unit', null);
            $set('price_per_base_unit', null);

            return;
        }

        $set('base_qty', $baseQty);
        $set('base_unit', RawMaterial::baseUnitFor(RawMaterial::unitFamily($get('input_unit'))) ?? 'pcs');
        $set('price_per_base_unit', $hargaTotal > 0 ? $hargaTotal / $baseQty : null);
    }

    public static function getForm(): array
    {
        return [
            TextInput::make('name')
                ->translateLabel()
                ->required(),
            TextInput::make('sku')
                ->unique(
                    ignoreRecord: true
                )
                ->hint(__('Warehouse::app.raw_material.sku_hint'))
                ->translateLabel(),

            TextInput::make('input_qty')
                ->label(__('Warehouse::app.raw_material.purchase_quantity'))
                ->helperText(__('Warehouse::app.raw_material.purchase_quantity_helper'))
                ->numeric()
                ->minValue(0)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBasePricing($get, $set))
                ->columnSpan(1)
                ->required(),
            TextInput::make('input_unit')
                ->label(__('Warehouse::app.raw_material.purchase_unit'))
                ->helperText(__('Warehouse::app.raw_material.purchase_unit_helper'))
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBasePricing($get, $set))
                ->columnSpan(1)
                ->required(),
            TextInput::make('harga_total')
                ->label(__('Warehouse::app.raw_material.total_price_paid'))
                ->mask(RawJs::make('$money($input)'))
                ->stripCharacters(',')
                ->numeric()
                ->prefix(Setting::get('currency', 'IDR'))
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBasePricing($get, $set))
                ->columnSpan(1)
                ->required(),

            TextInput::make('base_quantity_override')
                ->label(__('Warehouse::app.raw_material.unpacked_quantity'))
                ->helperText(__('Warehouse::app.raw_material.unpacked_quantity_helper'))
                ->numeric()
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBasePricing($get, $set))
                ->columnSpan(1),
            TextInput::make('base_qty')
                ->label(__('Warehouse::app.raw_material.base_quantity'))
                ->disabled()
                ->dehydrated()
                ->numeric()
                ->columnSpan(1),
            TextInput::make('base_unit')
                ->label(__('Warehouse::app.raw_material.base_unit'))
                ->disabled()
                ->dehydrated()
                ->columnSpan(1),
            TextInput::make('price_per_base_unit')
                ->label(__('Warehouse::app.raw_material.price_per_base_unit'))
                ->disabled()
                ->dehydrated()
                ->numeric()
                ->prefix(Setting::get('currency', 'IDR'))
                ->columnSpan(1),

            TextInput::make('quantity')
                ->label(__('Warehouse::app.raw_material.stock_on_hand'))
                ->helperText(__('Warehouse::app.raw_material.stock_on_hand_helper'))
                ->translateLabel()
                ->numeric()
                ->required(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema(static::getForm());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->translateLabel(),
                TextColumn::make('sku')
                    ->searchable()
                    ->translateLabel(),
                TextColumn::make('quantity')
                    ->label(__('Warehouse::app.raw_material.stock_on_hand'))
                    ->suffix(fn (RawMaterial $record) => ' '.str($record->base_unit)->upper()),
                TextColumn::make('purchase')
                    ->label(__('Warehouse::app.raw_material.purchase'))
                    ->getStateUsing(fn (RawMaterial $record) => sprintf(
                        '%s %s',
                        (float) $record->input_qty,
                        str($record->input_unit)->upper(),
                    )),
                TextColumn::make('harga_total')
                    ->label(__('Warehouse::app.raw_material.total_price'))
                    ->money(
                        currency: Setting::get('currency', 'IDR'),
                        locale: Profile::get()->locale
                    ),
                TextColumn::make('base_qty')
                    ->label(__('Warehouse::app.raw_material.base_quantity_column'))
                    ->getStateUsing(fn (RawMaterial $record) => sprintf(
                        '%s %s',
                        (float) $record->base_qty,
                        str($record->base_unit)->upper(),
                    )),
                TextColumn::make('price_per_base_unit')
                    ->label(__('Warehouse::app.raw_material.price_per_base_unit'))
                    ->money(
                        currency: Setting::get('currency', 'IDR'),
                        locale: Profile::get()->locale
                    ),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->disabled(fn (RawMaterial $record) => self::isUsedInRecipe($record))
                    ->tooltip(fn (RawMaterial $record) => self::isUsedInRecipe($record)
                        ? __('Warehouse::app.raw_material.used_by_recipe')
                        : null),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->before(function (Tables\Actions\DeleteBulkAction $action, Collection $records) {
                            $used = $records->filter(fn (RawMaterial $record) => self::isUsedInRecipe($record));

                            if ($used->isEmpty()) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title(__('Warehouse::app.raw_material.used_by_recipes'))
                                ->body($used->pluck('name')->implode(', '))
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }

    /**
     * A material referenced by a recipe line cannot be deleted: the foreign
     * key would fail and the user would see a raw SQL error.
     */
    private static function isUsedInRecipe(RawMaterial $record): bool
    {
        return ProductionRecipeItem::query()
            ->where('raw_material_id', $record->getKey())
            ->exists();
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRawMaterials::route('/'),
            'create' => Pages\CreateRawMaterial::route('/create'),
            'edit' => Pages\EditRawMaterial::route('/{record}/edit'),
        ];
    }
}
