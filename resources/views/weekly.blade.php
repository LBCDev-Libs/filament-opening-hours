<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{ $getChildSchema()->extraAttributes(['style' => 'row-gap: .625rem']) }}
</x-dynamic-component>
