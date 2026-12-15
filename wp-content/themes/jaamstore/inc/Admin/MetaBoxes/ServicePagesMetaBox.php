<?php
namespace JaamStore\Admin\MetaBoxes;

final class ServicePagesMetaBox {
    public static function fields(): array {
        return [
            'faq'=>['سوالات متداول',[
                'faq_sections'=>['بخش‌های پرسش و پاسخ','rows',[],[
                    'title'=>['موضوع'], 'questions'=>['پرسش‌ها','rows',[],['title'=>['پرسش'],'answer'=>['پاسخ','rich']]],
                ]],
            ]],
            'terms'=>['قوانین و مقررات',[
                'terms_notice'=>['هشدار بالای صفحه','area'],
                'clauses'=>['بندهای قوانین • خالی برای استفاده از تیترهای متن برگه','rows',[],['title'=>['سرفصل'],'body'=>['متن بند','rich']]],
            ]],
            'licenses'=>['مجوزهای فروشگاه',[
                'license_title'=>['عنوان کارت','text','مجوزهای شرکت همراه جم اسپادانا'], 'license_description'=>['توضیحات','area'],
                'badges'=>['اینماد، ساماندهی و اتحادیه','rows',[],['title'=>['نام مجوز'],'image'=>['تصویر','image'],'html'=>['کد نماد (پیوند و تصویر امن)','badge']]],
            ]],
            'contact'=>['ارتباط با ما • اطلاعات اصلی از تنظیمات تماس جم استور',[
                'contact_art'=>['تصویر فروشگاه','image','store/gear.webp'], 'map_embed'=>['کد iframe گوگل، نشان یا بلد','map'],
                'channels'=>['شعب و راه‌های ارتباطی','rows',[],['title'=>['عنوان'],'details'=>['ساعات کار و نشانی','area'],'url'=>['لینک','url']]],
            ]],
        ];
    }
}
