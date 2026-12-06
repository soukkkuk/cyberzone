{{-- Các ô của form khuyến mãi. $locked = mã đã dùng: chỉ sửa tên, ngày kết thúc, bật/tắt. --}}
<div class="col-md-4"><input class="form-control form-control-sm" name="code" value="{{ $p->code ?? '' }}" placeholder="CODE" @disabled($locked) required></div>
<div class="col-md-8"><input class="form-control form-control-sm" name="name" value="{{ $p->name ?? '' }}" placeholder="Campaign name" required maxlength="100"></div>
<div class="col-md-4">
    <select class="form-select form-select-sm" name="discount_type" @disabled($locked)>
        @foreach (['Percent' => '% off', 'Fixed' => 'VND off'] as $v => $l)<option value="{{ $v }}" @selected(($p->discount_type ?? 'Percent') === $v)>{{ $l }}</option>@endforeach
    </select>
</div>
<div class="col-md-4"><input class="form-control form-control-sm" type="number" name="discount_value" min="1" value="{{ $p->discount_value ?? '' }}" placeholder="Value" @disabled($locked) required></div>
<div class="col-md-4">
    <select class="form-select form-select-sm" name="applies_to" @disabled($locked)>
        @foreach (['Play' => 'Play time', 'Product' => 'Food & drinks', 'All' => 'Everything'] as $v => $l)<option value="{{ $v }}" @selected(($p->applies_to ?? 'All') === $v)>{{ $l }}</option>@endforeach
    </select>
</div>
<div class="col-md-4"><input class="form-control form-control-sm" type="number" name="min_amount" min="0" value="{{ $p->min_amount ?? 0 }}" title="Minimum amount" @disabled($locked) required></div>
<div class="col-md-4"><input class="form-control form-control-sm" type="date" name="start_date" value="{{ $p->start_date ?? today()->toDateString() }}" @disabled($locked) required></div>
<div class="col-md-4"><input class="form-control form-control-sm" type="date" name="end_date" value="{{ $p->end_date ?? today()->addMonth()->toDateString() }}" required></div>
<div class="col-md-4">
    <select class="form-select form-select-sm" name="is_active">
        <option value="1" @selected(($p->is_active ?? 1) == 1)>On</option><option value="0" @selected(($p->is_active ?? 1) == 0)>Off</option>
    </select>
</div>
