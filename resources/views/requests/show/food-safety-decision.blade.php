<div class="card mb-3 border-danger">
    <div class="card-header bg-danger text-white"><strong>{{ __('FoodSafetyDecision') }}</strong></div>
    <div class="card-body">
        <form action="{{ route('requests.food-safety', $mr) }}" method="post">
            @csrf
            <x-form.input name="affected_product" :label="__('AffectedProduct')" :value="$mr->affected_product" :wrap="false" class="mb-2" maxlength="500" placeholder="{{ __('AffectedProductPlaceholder') }}" />
            <x-form.textarea name="food_safety_decision" :label="__('FoodSafetyDecision')" :value="$mr->food_safety_decision" :wrap="false" class="mb-2" required maxlength="1000" placeholder="{{ __('FoodSafetyDecisionPlaceholder') }}" />
            <button class="btn btn-danger w-100">{{ __('Save') }}</button>
        </form>
    </div>
</div>
