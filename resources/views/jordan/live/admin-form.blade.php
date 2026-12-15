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
<form class="stack" method="POST" action="{{ route('admin.save',[$tab,$row?->id]) }}" enctype="multipart/form-data">@csrf
    @include('jordan.live.work-fields',['fields'=>$fields,'values'=>$row?->getAttributes()??array_replace(['is_active'=>1,'is_deleted'=>0],old() ?? [])])
    <div><button class="btn">{{ $row?'Save changes':'Create' }}</button></div>
</form>
