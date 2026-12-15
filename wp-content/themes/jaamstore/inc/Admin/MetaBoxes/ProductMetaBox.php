<?php
namespace JaamStore\Admin\MetaBoxes;

final class ProductMetaBox {
    public static function fields(): array {
        return [
            'short_name'=>['نام کوتاه کارت • پیش‌فرض از عنوان محصول'], 'caption'=>['زیرعنوان • پیش‌فرض از حافظه و رم'],
            'price_mode'=>['روش فروش','select','auto',['auto'=>'خودکار بر اساس قیمت و موجودی','inquiry'=>'فقط استعلام تلفنی']],
            'colors'=>['رنگ‌ها • در صورت خالی بودن از ویژگی رنگ','rows',[],['title'=>['نام رنگ'],'color'=>['کد رنگ','color','#242630']]],
            'warranty'=>['گارانتی'], 'in_box'=>['اقلام همراه کالا'],
            'custom_specs'=>['مشخصات فنی','rows',[],['group'=>['گروه مشخصات','spec'],'title'=>['ویژگی'],'value'=>['مقدار']]],
        ];
    }
}
