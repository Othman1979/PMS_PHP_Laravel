<option value="">{{ __('OtherNoEquipment') }}</option>
@foreach ($equipment as $e)
    <option value="{{ $e->id }}" data-department="{{ $e->department_id }}" @selected((int) old('equipment_id', $selectedEquipment) === $e->id)>{{ $e->code }} - {{ $e->name }}{{ $e->department ? ' · '.$e->department->localized_name : '' }}</option>
@endforeach
