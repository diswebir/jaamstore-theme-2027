# fix3 notes (یادداشت بردار، بعد پاک کن)
- HEAD 8c114e8؛ سنتز: ۱ بازگشت Store/SQL/ایندکس جدّ، ۲ baseline سه فایل+C8، ۳ restoreFocus پنهان (+applyState سبد اگر ارزان).
- سقف رشد: StoreTransform 400/400 پر، ClassicArchive 372/373، CartWc 376/387، StoreApiPriceGuard 406/580، IndexHooks 286/320، IndexWooSource 498/514. منطق بازگشت در فایل اصلی گارد؛ در traitها خالصه/فشرده.
- طرح ۱: resolveStates/stateFromPost تجمیعی (نوه بد=inquiry، public خودش) + stateFromObject فرزندان + groupedChildState بازگشتی روی _children با visited + گسترش collectIds ترانزیتیو (resolver سفارشی هم نوه را ببیند)؛ SQL چندسطحه + زنجیره عمیق‌تر از سقف fail-closed؛ enqueueGroupedParents جدّها (BFS روی groupedParentIds).
- JS: بودجه single حاشیه ۱۲B؛ product-card در single هست → applyState فقط اگر بودجه سبز ماند.
