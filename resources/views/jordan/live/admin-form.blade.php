@php
    $fields = $tab==='categories' ? [
        'name'=>['Name','text',null,true],'type'=>['Type','select',['destination'=>'Destination','provider'=>'Provider','service'=>'Service'],true],
        'parent_id'=>['Parent category ID','number'],'description'=>['Description','textarea'],'commission_rate'=>['Commission (%)','number','.001'],
        'is_active'=>['Active','select',[1=>'Yes',0=>'No'],true],'is_deleted'=>['Archive','select',[0=>'No',1=>'Yes'],true],
    ] : [
        'name'=>['Name','text',null,true],'category_id'=>['Category','select',$categories->pluck('name','id')->all(),true],
        'governorate'=>['Governorate','text',null,true],'address'=>['Address','text'],'description'=>['Description','textarea',null,true],
        'history'=>['History','textarea'],'famous_for'=>['Highlights','textarea'],'latitude'=>['Latitude','number','.0000001'],
        'longitude'=>['Longitude','number','.0000001'],'entry_fee'=>['Entry fee (JOD)','number','.001'],
        'recommended_duration'=>['Visit duration (minutes)','number'],'official_url'=>['Official website','url'],
        'image'=>['Primary image','file','image/png,image/jpeg,image/webp'],'is_active'=>['Active','select',[1=>'Yes',0=>'No'],true],
        'is_deleted'=>['Archive','select',[0=>'No',1=>'Yes'],true],
    ];
@endphp
<form @if($tab==='destinations') class="ad-wizard" novalidate @else class="stack" @endif method="POST" action="{{ route('admin.save',[$tab,$row?->id]) }}" enctype="multipart/form-data">@csrf
    @php($values = $row?->getAttributes() ?? array_replace(['is_active'=>1,'is_deleted'=>0],old() ?? []))
    @if($tab==='destinations')
        @php($steps = [
                'Basic details'=>['name','category_id','governorate','address','image'],
                'Content'=>['description','history','famous_for'],
                'Visit & status'=>['latitude','longitude','entry_fee','recommended_duration','official_url','is_active','is_deleted'],
        ])
        <ol class="ad-wizard__steps" aria-label="Destination form progress">
            @foreach($steps as $title=>$names)
                <li @if($loop->first) aria-current="step" @endif><span>{{ $loop->iteration }}</span>{{ $title }}</li>
            @endforeach
        </ol>
        <div class="ad-wizard__body">
            @foreach($steps as $title=>$names)
                <section class="ad-wizard__fields" aria-label="{{ $title }}" @unless($loop->first) hidden @endunless>
                    @include('jordan.live.work-fields',['fields'=>array_intersect_key($fields,array_flip($names)),'values'=>$values])
                </section>
            @endforeach
        </div>
        <footer class="ad-wizard__footer">
            <span data-wizard-count aria-live="polite">Step 1 of 3</span>
            <button type="button" data-destination-close>Cancel</button>
            <button type="button" class="btn secondary" data-wizard-back hidden>Back</button>
            <button type="button" class="btn" data-wizard-next>Continue →</button>
            <button type="submit" class="btn" hidden>{{ $row?'Save changes':'Create destination' }}</button>
        </footer>
    @else
        @include('jordan.live.work-fields',['fields'=>$fields,'values'=>$values])
        <div><button class="btn">{{ $row?'Save changes':'Create' }}</button></div>
    @endif
</form>
