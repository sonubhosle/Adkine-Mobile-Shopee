<?php

/**
 * Customer-facing legal copy supplied by Adkine Mobile Shop & Repairing Center.
 * Each policy has an English and Marathi rendering so that the selected storefront
 * language also applies to legal pages.
 */
function legal_policies(): array
{
    $contact = [
        'name' => 'Adkine Mobile Shop & Repairing Center',
        'email' => setting('site_email', 'support@mobileshop.com'),
        'phone' => setting('site_phone', '+91 98765 43210'),
        'address' => setting('store_address', 'Maharashtra, India'),
    ];

    return [
        'privacy' => [
            'path' => '/privacy-policy.php',
            'icon' => 'shield-check',
            'en' => [
                'title' => 'Privacy Policy',
                'intro' => 'How we collect, use, store, and protect your information when you shop with us or use our repair services.',
                'sections' => [
                    ['Introduction', [
                        'Welcome to ' . $contact['name'] . '. We respect your privacy and are committed to protecting your personal information.',
                        'This Privacy Policy explains how we collect, use, store, and protect your information when you visit our website, purchase mobile phones or accessories, or use our mobile repairing services.',
                        'By accessing or using our website and services, you agree to this Privacy Policy.',
                    ]],
                    ['Information We Collect', [
                        ['Personal Information: Name, phone number, email address, and contact details.', 'Device Information: Mobile brand, model, IMEI number (where required), and device details.', 'Repair Information: Repair requests, device problems, service details, and repair status.', 'Transaction Information: Purchase history, invoices, order details, and payment status.', 'Technical Information: IP address, browser type, device type, and website usage information.'],
                    ]],
                    ['How We Use Your Information', [[
                        'To process customer enquiries and orders.', 'To provide mobile phone and accessory sales services.', 'To provide mobile repairing and maintenance services.', 'To communicate order confirmations and repair updates.', 'To generate invoices and maintain transaction records.', 'To respond to customer questions and complaints.', 'To improve our website and customer experience.', 'To prevent fraudulent activities and protect our business.',
                    ]]],
                    ['Mobile Repairing and Device Privacy', [
                        'When customers submit their mobile phones for repair, we may collect necessary device information to identify the device and perform the requested service.',
                        'We do not intentionally access personal photos, videos, messages, contacts, or other private data unless access is necessary for a specific repair or testing purpose and is appropriately authorized by the customer.',
                        'Customers are advised to back up their important data before submitting their devices for repair.',
                    ]],
                    ['Payment Information', [
                        'Payments made through our website or services may be processed by third-party payment providers.',
                        'We do not intentionally store complete debit card numbers, credit card details, UPI PINs, or banking passwords on our website.',
                        "All payment transactions are subject to the respective payment provider's terms and privacy policies.",
                    ]],
                    ['Cookies and Website Tracking', [
                        'Our website may use cookies and similar technologies to improve website functionality, understand visitor behaviour, remember preferences, and improve the browsing experience.',
                        'Users can manage or disable cookies through their browser settings.',
                    ]],
                    ['Sharing of Information', [
                        'We do not sell, rent, or trade customers’ personal information.',
                        ['Payment service providers.', 'Delivery and shipping partners.', 'Website hosting and technology providers.', 'Authorized service partners.', 'Government authorities when required by applicable law.'],
                        'We share information only when necessary for the relevant purpose or legal requirement.',
                    ]],
                    ['Data Security', [
                        'We take reasonable technical and organizational measures to protect customers’ personal information against unauthorized access, misuse, loss, alteration, or disclosure.',
                        'However, no online platform or electronic storage system can guarantee complete security.',
                    ]],
                    ['Data Retention', [
                        'We retain personal information only for as long as necessary to provide our services, maintain business records, resolve disputes, and comply with applicable legal requirements.',
                        'When information is no longer required, we take reasonable steps to delete or securely dispose of it.',
                    ]],
                    ['Your Privacy Rights', [
                        ['Request access to their personal information.', 'Request correction of inaccurate information.', 'Request deletion of personal information where legally permitted.', 'Withdraw consent where processing is based on consent.', 'Raise privacy-related complaints or concerns.'],
                        'Customers can contact us to exercise their applicable privacy rights.',
                    ]],
                    ['Third-Party Links', [
                        'Our website may contain links to third-party websites or services. We are not responsible for the privacy practices, content, or security of external websites. Customers are encouraged to review the privacy policies of those websites.',
                    ]],
                    ["Children's Privacy", [
                        'We do not knowingly collect personal information from children without appropriate authorization or consent as required by applicable law.',
                    ]],
                    ['Changes to This Privacy Policy', [
                        'We reserve the right to update or modify this Privacy Policy at any time. Any changes will be published on this page with an updated Effective Date. Customers are encouraged to review this page periodically.',
                    ]],
                ],
            ],
            'mr' => [
                'title' => 'गोपनीयता धोरण',
                'intro' => 'आपण आमच्याकडून खरेदी करता किंवा दुरुस्ती सेवा वापरता तेव्हा आम्ही आपली माहिती कशी गोळा, वापर, साठवण आणि संरक्षण करतो.',
                'sections' => [
                    ['परिचय', ['' . $contact['name'] . ' मध्ये आपले स्वागत आहे. आम्ही आपल्या गोपनीयतेचा आदर करतो आणि वैयक्तिक माहितीचे संरक्षण करण्यास कटिबद्ध आहोत.', 'आपण वेबसाइटला भेट देता, मोबाईल फोन किंवा अॅक्सेसरीज खरेदी करता किंवा आमच्या मोबाईल दुरुस्ती सेवा वापरता तेव्हा आम्ही आपली माहिती कशी गोळा, वापर, साठवण आणि संरक्षित करतो हे या धोरणात स्पष्ट केले आहे.', 'आमची वेबसाइट व सेवा वापरून आपण या गोपनीयता धोरणास सहमती देता.']],
                    ['आम्ही गोळा करीत असलेली माहिती', [['वैयक्तिक माहिती: नाव, फोन क्रमांक, ईमेल पत्ता आणि संपर्क तपशील.', 'डिव्हाइस माहिती: मोबाईल ब्रँड, मॉडेल, IMEI क्रमांक (आवश्यक असल्यास) आणि डिव्हाइस तपशील.', 'दुरुस्ती माहिती: दुरुस्ती विनंत्या, डिव्हाइसच्या समस्या, सेवेचे तपशील आणि दुरुस्तीची स्थिती.', 'व्यवहार माहिती: खरेदी इतिहास, इनव्हॉइस, ऑर्डर तपशील आणि पेमेंटची स्थिती.', 'तांत्रिक माहिती: IP पत्ता, ब्राउझर प्रकार, डिव्हाइस प्रकार आणि वेबसाइट वापराची माहिती.']]],
                    ['आपली माहिती कशी वापरतो', [['ग्राहकांच्या चौकशा आणि ऑर्डर प्रक्रिया करण्यासाठी.', 'मोबाईल फोन व अॅक्सेसरीज विक्री सेवा देण्यासाठी.', 'मोबाईल दुरुस्ती आणि देखभाल सेवा देण्यासाठी.', 'ऑर्डर पुष्टीकरणे आणि दुरुस्ती अद्यतने कळवण्यासाठी.', 'इनव्हॉइस तयार करण्यासाठी आणि व्यवहार नोंदी ठेवण्यासाठी.', 'ग्राहकांच्या प्रश्नांना व तक्रारींना प्रतिसाद देण्यासाठी.', 'वेबसाइट आणि ग्राहक अनुभव सुधारण्यासाठी.', 'फसवणूक टाळण्यासाठी आणि आमच्या व्यवसायाचे संरक्षण करण्यासाठी.']]],
                    ['मोबाईल दुरुस्ती आणि डिव्हाइस गोपनीयता', ['दुरुस्तीसाठी मोबाईल दिल्यावर, डिव्हाइसची ओळख पटवण्यासाठी आणि मागितलेली सेवा देण्यासाठी आवश्यक डिव्हाइस माहिती गोळा केली जाऊ शकते.', 'विशिष्ट दुरुस्ती किंवा चाचणीसाठी प्रवेश आवश्यक असेल आणि ग्राहकाने योग्य परवानगी दिली असेल, तेव्हाच आम्ही फोटो, व्हिडिओ, संदेश, संपर्क किंवा इतर खाजगी माहितीचा प्रवेश करतो.', 'दुरुस्तीसाठी डिव्हाइस देण्यापूर्वी महत्त्वाच्या डेटाचा बॅकअप घ्यावा.']],
                    ['पेमेंट माहिती', ['आमच्या वेबसाइट किंवा सेवांद्वारे होणारी पेमेंट तृतीय-पक्ष पेमेंट प्रदात्यांकडून प्रक्रिया केली जाऊ शकतात.', 'आम्ही वेबसाइटवर संपूर्ण डेबिट कार्ड क्रमांक, क्रेडिट कार्ड तपशील, UPI PIN किंवा बँकिंग पासवर्ड जाणूनबुजून साठवत नाही.', 'सर्व पेमेंट व्यवहार संबंधित पेमेंट प्रदात्याच्या अटी आणि गोपनीयता धोरणांच्या अधीन असतात.']],
                    ['कुकीज आणि वेबसाइट ट्रॅकिंग', ['वेबसाइटची कार्यक्षमता सुधारणे, वापरकर्त्यांचे वर्तन समजून घेणे, प्राधान्ये लक्षात ठेवणे आणि ब्राउझिंग अनुभव सुधारणे यासाठी आम्ही कुकीज आणि तत्सम तंत्रज्ञान वापरू शकतो.', 'वापरकर्ते ब्राउझर सेटिंग्जमधून कुकीज व्यवस्थापित किंवा निष्क्रिय करू शकतात.']],
                    ['माहितीची देवाणघेवाण', ['आम्ही ग्राहकांची वैयक्तिक माहिती विकत, भाड्याने देत किंवा व्यापारात वापरत नाही.', ['पेमेंट सेवा प्रदाते.', 'डिलिव्हरी आणि शिपिंग भागीदार.', 'वेबसाइट होस्टिंग व तंत्रज्ञान प्रदाते.', 'अधिकृत सेवा भागीदार.', 'लागू कायद्यानुसार आवश्यक असल्यास सरकारी प्राधिकरणे.'], 'संबंधित उद्देश किंवा कायदेशीर गरज असेल तेव्हाच आवश्यक माहिती शेअर केली जाते.']],
                    ['डेटा सुरक्षा', ['अनधिकृत प्रवेश, गैरवापर, नुकसान, बदल किंवा उघड होण्यापासून ग्राहकांची वैयक्तिक माहिती सुरक्षित ठेवण्यासाठी आम्ही वाजवी तांत्रिक आणि संस्थात्मक उपाय करतो.', 'तथापि, कोणतेही ऑनलाइन व्यासपीठ किंवा इलेक्ट्रॉनिक संचयन प्रणाली पूर्ण सुरक्षिततेची हमी देऊ शकत नाही.']],
                    ['डेटा जतन', ['आमच्या सेवा देण्यासाठी, व्यावसायिक नोंदी ठेवण्यासाठी, वाद सोडवण्यासाठी आणि लागू कायदेशीर आवश्यकता पाळण्यासाठी जेवढा आवश्यक असेल तेवढाच काळ वैयक्तिक माहिती ठेवली जाते.', 'माहितीची गरज नसल्यावर ती हटवण्यासाठी किंवा सुरक्षितपणे विल्हेवाट लावण्यासाठी वाजवी पावले उचलली जातात.']],
                    ['आपले गोपनीयता हक्क', [['आपल्या वैयक्तिक माहितीचा प्रवेश मागणे.', 'चुकीची माहिती दुरुस्त करण्याची विनंती करणे.', 'कायद्याने परवानगी असल्यास वैयक्तिक माहिती हटवण्याची विनंती करणे.', 'संमतीवर आधारित प्रक्रियेसाठी संमती मागे घेणे.', 'गोपनीयतेशी संबंधित तक्रार किंवा चिंता नोंदवणे.'], 'लागू गोपनीयता हक्क वापरण्यासाठी ग्राहक आमच्याशी संपर्क करू शकतात.']],
                    ['तृतीय-पक्ष दुवे', ['आमच्या वेबसाइटवर तृतीय-पक्ष वेबसाइट किंवा सेवांचे दुवे असू शकतात. बाह्य वेबसाइटच्या गोपनीयता पद्धती, मजकूर किंवा सुरक्षेसाठी आम्ही जबाबदार नाही. त्या वेबसाइटची गोपनीयता धोरणे तपासावीत.']],
                    ['मुलांची गोपनीयता', ['लागू कायद्यानुसार आवश्यक योग्य अधिकृतता किंवा संमतीशिवाय आम्ही जाणूनबुजून मुलांकडून वैयक्तिक माहिती गोळा करत नाही.']],
                    ['या धोरणातील बदल', ['हे गोपनीयता धोरण कधीही अद्यतनित किंवा बदलण्याचा अधिकार आम्ही राखून ठेवतो. कोणतेही बदल सुधारित प्रभावी तारखेसह या पृष्ठावर प्रकाशित केले जातील. ग्राहकांनी हे पृष्ठ नियमितपणे पाहावे.']],
                ],
            ],
        ],
        'payments' => [
            'path' => '/payment-returns.php',
            'icon' => 'receipt-indian-rupee',
            'en' => [
                'title' => 'Payment & Returns Policy',
                'intro' => 'Payment methods, cancellations, returns, refunds, replacements, and mobile repairing service conditions.',
                'sections' => [
                    ['Introduction', ['Welcome to ' . $contact['name'] . '. This Payment & Returns Policy explains the payment methods, order cancellations, returns, refunds, replacements, and mobile repairing service conditions applicable to purchases made through our website or shop.', 'By purchasing our products or using our services, customers agree to this policy.']],
                    ['Accepted Payment Methods', [['UPI Payments (Google Pay, PhonePe, Paytm, etc.).', 'Debit Cards.', 'Credit Cards.', 'Net Banking.', 'Cash Payments at Our Shop.', 'Other payment methods made available during checkout.'], 'Available payment options may vary.']],
                    ['Payment Terms', [['Customers must complete payment according to the payment instructions provided during checkout.', 'Orders will be processed after successful payment confirmation.', 'Customers should verify the payment amount and order details before completing payment.', 'Any applicable additional charges will be displayed before payment confirmation.', 'Customers should never share their UPI PIN, OTP, or banking passwords with anyone.']]],
                    ['Order Cancellation Policy', [['Customers may request order cancellation before the product has been dispatched.', 'Cancellation requests after dispatch may not be accepted.', 'If an order is successfully cancelled and a refund is applicable, the refund will be processed through the original payment method wherever possible.', 'Special orders and products purchased specifically for a customer may have different cancellation conditions, which will be communicated before purchase.']]],
                    ['Product Return Policy', [['The product received is damaged.', 'The product received is defective.', 'The wrong product or model has been delivered.', 'The product has a manufacturing defect covered under applicable warranty terms.'], 'Customers should report eligible return requests within 7 days of receiving the product.', 'The product should be returned with its original packaging, accessories, invoice, and included items wherever applicable.', 'All return requests are subject to inspection and verification.']],
                    ['Non-Returnable Products', [['Products physically damaged by customers.', 'Products damaged due to improper handling or misuse.', 'Products without proof of purchase.', 'Products with missing accessories or packaging.', 'Customized products or products specially ordered for a customer, subject to applicable consumer rights.']]],
                    ['Refund Policy', [['Refunds will be considered after the returned product has been inspected and approved.', 'Approved refunds will generally be initiated within 7–10 business days.', 'Refunds will be processed through the original payment method wherever possible.', 'The actual refund crediting time may depend on the bank or payment provider.', 'Customers will be informed about the refund status.']]],
                    ['Mobile Repairing Service Policy', [['Repair charges will be communicated to customers before proceeding with the repair.', 'Customers must approve the repair estimate before repair work begins.', 'Advance payments, if applicable, will be communicated before service confirmation.', 'Once repair work has started, cancellation may involve charges for labour, spare parts, and services already provided.', 'Any applicable charges will be communicated to the customer.', 'Repair service warranty, if provided, will be mentioned separately on the service invoice.']]],
                    ['Repair Payment & No-Refund Policy', [['Once mobile repairing work has been completed, the payment made for the repair service is non-refundable.', 'No refund will be provided for completed repair work merely because the customer changes their mind or no longer requires the service.', 'Customers are requested to check and confirm the repair service before making the final payment.', 'Advance payments for spare parts or repair services may be non-refundable once parts have been specially ordered or repair work has started, provided this condition was disclosed and agreed to in advance.', 'If a repair is defective, improperly performed, or does not meet applicable service obligations, customers may contact us for an appropriate resolution.', 'Nothing in this policy limits customers’ rights under applicable Indian consumer protection laws.']]],
                    ['Warranty Policy', [['Manufacturer warranty is subject to the manufacturer’s terms and conditions.', 'Accessories and other products may have different warranty periods.', 'Physical damage, liquid damage, unauthorized repairs, and misuse may not be covered under warranty.', 'Repair warranty, if offered, applies to the specific repair work mentioned on the service invoice.', 'Warranty claims are subject to inspection and applicable warranty conditions.']]],
                    ['Damaged or Incorrect Products', ['If customers receive a damaged, defective, or incorrect product, they should contact us as soon as possible.', ['Order or invoice number.', 'Product details.', 'Description of the issue.', 'Supporting photographs or videos, where available.'], 'Our team will review the complaint and provide an appropriate resolution.']],
                ],
            ],
            'mr' => [
                'title' => 'पेमेंट आणि परतावा धोरण', 'intro' => 'पेमेंट पद्धती, रद्दीकरण, परतावा, रिफंड, बदल आणि मोबाईल दुरुस्ती सेवेच्या अटी.',
                'sections' => [
                    ['परिचय', ['' . $contact['name'] . ' मध्ये आपले स्वागत आहे. या धोरणात वेबसाइट किंवा दुकानातून झालेल्या खरेदीसाठी पेमेंट पद्धती, ऑर्डर रद्दीकरण, परतावा, रिफंड, बदल आणि मोबाईल दुरुस्ती सेवा अटी स्पष्ट केल्या आहेत.', 'आमची उत्पादने खरेदी करून किंवा सेवा वापरून ग्राहक या धोरणास सहमती देतात.']],
                    ['स्वीकारल्या जाणाऱ्या पेमेंट पद्धती', [['UPI पेमेंट (Google Pay, PhonePe, Paytm इ.).', 'डेबिट कार्ड.', 'क्रेडिट कार्ड.', 'नेट बँकिंग.', 'आमच्या दुकानात रोख पेमेंट.', 'चेकआउटदरम्यान उपलब्ध इतर पेमेंट पद्धती.'], 'उपलब्ध पेमेंट पर्याय बदलू शकतात.']],
                    ['पेमेंट अटी', [['चेकआउटदरम्यान दिलेल्या सूचनांनुसार पेमेंट पूर्ण करणे आवश्यक आहे.', 'यशस्वी पेमेंट पुष्टीनंतर ऑर्डर प्रक्रिया केली जाईल.', 'पेमेंटपूर्वी रक्कम आणि ऑर्डर तपशील तपासावेत.', 'लागू असलेले अतिरिक्त शुल्क पेमेंट पुष्टीपूर्वी दाखवले जाईल.', 'UPI PIN, OTP किंवा बँकिंग पासवर्ड कोणासही देऊ नये.']]],
                    ['ऑर्डर रद्दीकरण धोरण', [['उत्पादन पाठवण्यापूर्वी ग्राहक ऑर्डर रद्द करण्याची विनंती करू शकतात.', 'पाठवल्यानंतरच्या रद्दीकरण विनंत्या स्वीकारल्या जाणार नाहीत.', 'ऑर्डर यशस्वीपणे रद्द झाल्यास आणि रिफंड लागू असल्यास, शक्य तिथे मूळ पेमेंट पद्धतीने रिफंड केला जाईल.', 'ग्राहकासाठी खास मागवलेल्या विशेष ऑर्डर किंवा उत्पादनांसाठी वेगळ्या रद्दीकरण अटी असू शकतात; त्या खरेदीपूर्वी कळवल्या जातील.']]],
                    ['उत्पादन परतावा धोरण', [['मिळालेले उत्पादन खराब आहे.', 'मिळालेले उत्पादन सदोष आहे.', 'चुकीचे उत्पादन किंवा मॉडेल दिले गेले आहे.', 'उत्पादनात लागू वॉरंटीअंतर्गत येणारा उत्पादन-दोष आहे.'], 'पात्र परतावा विनंती उत्पादन मिळाल्यापासून 7 दिवसांच्या आत कळवावी.', 'लागू असल्यास मूळ पॅकेजिंग, अॅक्सेसरीज, इनव्हॉइस आणि समाविष्ट वस्तूंसह उत्पादन परत करावे.', 'सर्व परतावा विनंत्या तपासणी आणि पडताळणीच्या अधीन आहेत.']],
                    ['परतावा न मिळणारी उत्पादने', [['ग्राहकामुळे भौतिकरीत्या खराब झालेली उत्पादने.', 'चुकीचे हाताळणे किंवा गैरवापरामुळे खराब झालेली उत्पादने.', 'खरेदीचा पुरावा नसलेली उत्पादने.', 'अॅक्सेसरीज किंवा पॅकेजिंग नसलेली उत्पादने.', 'ग्राहकासाठी विशेष ऑर्डर केलेली किंवा सानुकूल उत्पादने, लागू ग्राहक हक्कांच्या अधीन.']]],
                    ['रिफंड धोरण', [['परत आलेल्या उत्पादनाची तपासणी व मंजुरीनंतर रिफंड विचारात घेतला जाईल.', 'मंजूर रिफंड साधारणतः 7–10 कामकाजाच्या दिवसांत सुरू केले जातील.', 'शक्य तिथे मूळ पेमेंट पद्धतीने रिफंड केला जाईल.', 'प्रत्यक्ष रिफंड जमा होण्याचा वेळ बँक किंवा पेमेंट प्रदात्यावर अवलंबून असू शकतो.', 'रिफंड स्थितीबद्दल ग्राहकांना कळवले जाईल.']]],
                    ['मोबाईल दुरुस्ती सेवा धोरण', [['दुरुस्ती सुरू करण्यापूर्वी शुल्क कळवले जाईल.', 'दुरुस्ती सुरू होण्यापूर्वी ग्राहकांनी अंदाजास मंजुरी देणे आवश्यक आहे.', 'लागू असल्यास आगाऊ पेमेंट सेवा पुष्टीपूर्वी कळवले जाईल.', 'दुरुस्ती सुरू झाल्यावर रद्दीकरणात मजुरी, सुटे भाग आणि आधी दिलेल्या सेवांचे शुल्क लागू होऊ शकते.', 'लागू असलेले कोणतेही शुल्क ग्राहकास कळवले जाईल.', 'दुरुस्ती वॉरंटी असल्यास ती सेवा इनव्हॉइसवर स्वतंत्रपणे नमूद केली जाईल.']]],
                    ['दुरुस्ती पेमेंट आणि रिफंड नाही धोरण', [['मोबाईल दुरुस्तीचे काम पूर्ण झाल्यानंतर दुरुस्ती सेवेसाठी केलेले पेमेंट परत मिळणार नाही.', 'ग्राहकाने मत बदलल्यामुळे किंवा सेवा नको असल्यामुळे पूर्ण झालेल्या दुरुस्तीसाठी रिफंड दिला जाणार नाही.', 'अंतिम पेमेंटपूर्वी दुरुस्ती सेवा तपासून पुष्टी करावी.', 'सुटे भाग खास मागवले गेल्यावर किंवा दुरुस्ती सुरू झाल्यावर आगाऊ पेमेंट परत न मिळण्याजोगे असू शकते, जर ही अट आधी सांगितली आणि मान्य केली असेल.', 'दुरुस्ती सदोष, चुकीची किंवा लागू सेवा जबाबदाऱ्यांशी सुसंगत नसेल तर योग्य तोडग्यासाठी आमच्याशी संपर्क साधावा.', 'या धोरणातील कोणतीही गोष्ट लागू भारतीय ग्राहक संरक्षण कायद्यांतील ग्राहक हक्क मर्यादित करत नाही.']]],
                    ['वॉरंटी धोरण', [['निर्मात्याची वॉरंटी निर्मात्याच्या अटी व नियमांनुसार आहे.', 'अॅक्सेसरीज आणि इतर उत्पादनांचे वॉरंटी कालावधी वेगळे असू शकतात.', 'भौतिक नुकसान, द्रव नुकसान, अनधिकृत दुरुस्ती आणि गैरवापर वॉरंटीमध्ये येऊ शकत नाही.', 'दुरुस्ती वॉरंटी असल्यास ती इनव्हॉइसमध्ये नमूद केलेल्या विशिष्ट दुरुस्तीपुरती लागू असेल.', 'वॉरंटी दावे तपासणी आणि लागू अटींच्या अधीन आहेत.']]],
                    ['खराब किंवा चुकीची उत्पादने', ['ग्राहकांना खराब, सदोष किंवा चुकीचे उत्पादन मिळाल्यास शक्य तितक्या लवकर संपर्क करावा.', ['ऑर्डर किंवा इनव्हॉइस क्रमांक.', 'उत्पादन तपशील.', 'समस्येचे वर्णन.', 'उपलब्ध असल्यास सहाय्यक फोटो किंवा व्हिडिओ.'], 'आमची टीम तक्रारीचे पुनरावलोकन करून योग्य तोडगा देईल.']],
                ],
            ],
        ],
        'terms' => [
            'path' => '/terms-conditions.php', 'icon' => 'file-text',
            'en' => [
                'title' => 'Terms & Conditions', 'intro' => 'The terms governing your use of our website, products, and mobile repair services.',
                'sections' => [
                    ['Introduction', ['Welcome to ' . $contact['name'] . '. These Terms & Conditions govern your access to and use of our website, products, and services.', 'By accessing our website, placing an order, purchasing products, or using our mobile repairing services, you agree to comply with these Terms & Conditions. If you do not agree with these terms, please do not use our website or services.']],
                    ['Our Services', [['Mobile phone sales.', 'Mobile accessories sales.', 'Mobile phone repairing and maintenance.', 'Mobile software and hardware troubleshooting.', 'Spare parts and replacement services.', 'Customer support and product-related enquiries.'], 'The availability of products and services may change from time to time.']],
                    ['Product Information', [['We make reasonable efforts to display accurate product descriptions, images, prices, and specifications.', 'Actual product appearance, colour, and specifications may vary depending on the manufacturer.', 'Product availability is subject to stock.', 'Prices may change without prior notice.', 'Customers are advised to verify product details before placing an order.']]],
                    ['Orders and Payments', [['Orders are subject to availability and payment confirmation.', 'Customers must provide accurate contact and delivery information.', 'Payments must be completed using the available payment methods.', 'We reserve the right to cancel orders in case of incorrect pricing, stock unavailability, suspected fraudulent activity, or other valid reasons.', 'Any applicable refund for cancelled orders will be handled according to our Payment & Returns Policy.']]],
                    ['Mobile Repairing Services', [['Customers must provide accurate information about their device and its problems.', 'Repair estimates will be communicated before repair work begins.', 'Repair work will proceed after customer approval.', 'Repair time may vary depending on the device condition and availability of spare parts.', 'Additional repairs or replacement parts may require separate customer approval.', 'Customers are advised to back up their important data before submitting their devices.', 'We are not responsible for data loss caused by circumstances beyond our reasonable control.']]],
                    ['Repair Service Payment Policy', [['Customers must pay the agreed repair charges for services performed.', 'Once repair work has been completed, the payment made for the repair service is non-refundable merely because the customer changes their mind.', 'Advance payments for specially ordered spare parts may be non-refundable once the order has been placed, provided the condition was disclosed and accepted.', 'Any additional repair charges will be communicated to the customer before proceeding.', 'This policy does not remove customers’ rights in cases of defective or improperly performed services under applicable law.']]],
                    ['Warranty Policy', [['Manufacturer warranties are governed by the respective manufacturer’s terms and conditions.', 'Repair warranties, if provided, will be mentioned separately on the service invoice.', 'Warranty coverage may exclude physical damage, liquid damage, unauthorized repairs, misuse, or accidental damage.', 'Customers must provide valid proof of purchase or repair service for warranty claims.', 'All warranty claims are subject to inspection and applicable warranty conditions.']]],
                    ['Returns and Refunds', [['Product returns and refunds are governed by our Payment & Returns Policy.', 'Eligible return requests must be submitted within the specified return period.', 'Products must be returned with their original accessories and packaging wherever applicable.', 'Completed mobile repairing services are generally non-refundable, subject to applicable consumer protection laws.', 'Approved refunds will be processed according to the applicable refund procedure.']]],
                    ['Customer Responsibilities', [['Provide accurate and complete information.', 'Use our website and services for lawful purposes.', 'Avoid submitting false orders or fraudulent enquiries.', 'Make payments according to the agreed terms.', 'Provide accurate device information when requesting repairs.', 'Maintain backups of important personal data before submitting devices for repair.', 'Treat our staff and service representatives respectfully.']]],
                    ['Website Usage', ['Customers must not:', ['Attempt unauthorized access to our website or systems.', 'Distribute harmful software, viruses, or malicious content.', 'Use our website for fraudulent or illegal activities.', 'Copy or misuse website content, branding, images, or materials without permission.', 'Interfere with the proper functioning of our website.'], 'We reserve the right to restrict access to users who violate these conditions.']],
                    ['Intellectual Property', ['All website content, including text, logos, graphics, images, designs, and branding, belongs to ' . $contact['name'] . ' or its respective owners, unless otherwise stated. Unauthorized copying, reproduction, distribution, or commercial use of our content is prohibited without prior written permission.']],
                    ['Third-Party Services and Links', ['Our website may contain links to third-party websites, payment gateways, or external services. We are not responsible for the content, security, availability, or privacy practices of third-party platforms. Customers should review the terms and policies of those third-party services before using them.']],
                    ['Limitation of Liability', ['We take reasonable steps to provide reliable products and services. However, to the extent permitted by applicable law, we are not responsible for indirect losses arising from website interruptions, third-party service failures, or circumstances beyond our reasonable control. Nothing in these Terms & Conditions excludes liability that cannot legally be excluded under applicable law.']],
                    ['Privacy Policy', ['We respect customer privacy and handle personal information according to our Privacy Policy. By using our website and services, customers acknowledge that their information may be collected and processed as described in our Privacy Policy and applicable data protection laws.']],
                    ['Changes to Terms & Conditions', ['We reserve the right to update or modify these Terms & Conditions whenever necessary. Updated terms will be published on this page with a revised Effective Date. Continued use of our website after changes are published will be subject to the updated terms, to the extent permitted by applicable law.']],
                    ['Governing Law and Jurisdiction', ['These Terms & Conditions shall be governed by the laws of India. Any disputes arising from the use of our website, products, or services shall be subject to the jurisdiction of competent courts in the applicable location in Maharashtra, India, subject to applicable law.']],
                ],
            ],
            'mr' => [
                'title' => 'अटी आणि नियम', 'intro' => 'आमची वेबसाइट, उत्पादने आणि मोबाईल दुरुस्ती सेवा वापरण्यास लागू असलेल्या अटी.',
                'sections' => [
                    ['परिचय', ['' . $contact['name'] . ' मध्ये आपले स्वागत आहे. या अटी आणि नियमांद्वारे आमची वेबसाइट, उत्पादने आणि सेवांचा तुमचा प्रवेश व वापर नियंत्रित केला जातो.', 'वेबसाइट वापरून, ऑर्डर देऊन, उत्पादने खरेदी करून किंवा आमच्या मोबाईल दुरुस्ती सेवा वापरून तुम्ही या अटी आणि नियमांचे पालन करण्यास सहमती देता. या अटी मान्य नसल्यास वेबसाइट किंवा सेवा वापरू नयेत.']],
                    ['आमच्या सेवा', [['मोबाईल फोन विक्री.', 'मोबाईल अॅक्सेसरीज विक्री.', 'मोबाईल फोन दुरुस्ती आणि देखभाल.', 'मोबाईल सॉफ्टवेअर आणि हार्डवेअर समस्या निवारण.', 'सुटे भाग आणि बदल सेवा.', 'ग्राहक सहाय्य आणि उत्पादन-संबंधित चौकशी.'], 'उत्पादने आणि सेवांची उपलब्धता वेळोवेळी बदलू शकते.']],
                    ['उत्पादन माहिती', [['अचूक उत्पादन वर्णन, प्रतिमा, किंमती आणि तपशील दाखवण्यासाठी आम्ही वाजवी प्रयत्न करतो.', 'प्रत्यक्ष उत्पादनाचा दिसणे, रंग आणि तपशील निर्मात्यानुसार बदलू शकतात.', 'उत्पादन उपलब्धता स्टॉकवर अवलंबून आहे.', 'किंमती पूर्वसूचनेशिवाय बदलू शकतात.', 'ऑर्डर देण्यापूर्वी उत्पादन तपशील तपासावा.']]],
                    ['ऑर्डर आणि पेमेंट', [['ऑर्डर उपलब्धता आणि पेमेंट पुष्टीच्या अधीन आहेत.', 'ग्राहकांनी अचूक संपर्क व डिलिव्हरी माहिती द्यावी.', 'उपलब्ध पेमेंट पद्धतीने पेमेंट पूर्ण करणे आवश्यक आहे.', 'चुकीची किंमत, स्टॉक उपलब्ध नसणे, संशयित फसवणूक किंवा इतर वैध कारणांसाठी ऑर्डर रद्द करण्याचा अधिकार आम्ही राखून ठेवतो.', 'रद्द केलेल्या ऑर्डरसाठी लागू रिफंड आमच्या पेमेंट आणि परतावा धोरणानुसार हाताळला जाईल.']]],
                    ['मोबाईल दुरुस्ती सेवा', [['डिव्हाइस आणि त्याच्या समस्यांबद्दल अचूक माहिती द्यावी.', 'दुरुस्ती सुरू होण्यापूर्वी अंदाज कळवला जाईल.', 'ग्राहकाच्या मंजुरीनंतर दुरुस्ती सुरू होईल.', 'डिव्हाइसची स्थिती आणि सुटे भागांच्या उपलब्धतेनुसार दुरुस्तीचा वेळ बदलू शकतो.', 'अतिरिक्त दुरुस्ती किंवा बदल भागांसाठी स्वतंत्र मंजुरी लागू शकते.', 'डिव्हाइस देण्यापूर्वी महत्त्वाच्या डेटाचा बॅकअप घ्यावा.', 'आमच्या वाजवी नियंत्रणाबाहेरील परिस्थितींमुळे झालेल्या डेटा नुकसानासाठी आम्ही जबाबदार नाही.']]],
                    ['दुरुस्ती सेवा पेमेंट धोरण', [['केलेल्या सेवांसाठी मान्य दुरुस्ती शुल्क भरावे लागेल.', 'दुरुस्ती पूर्ण झाल्यावर ग्राहकाने मत बदलल्यामुळे पेमेंट परत मिळणार नाही.', 'खास ऑर्डर केलेल्या सुट्या भागांसाठीची आगाऊ रक्कम ऑर्डर दिल्यानंतर परत न मिळण्याजोगी असू शकते, जर अट जाहीर व मान्य केली असेल.', 'अतिरिक्त दुरुस्ती शुल्क आधी कळवले जाईल.', 'हे धोरण लागू कायद्यानुसार सदोष किंवा अयोग्यरीत्या केलेल्या सेवांमध्ये ग्राहकांचे हक्क काढून घेत नाही.']]],
                    ['वॉरंटी धोरण', [['निर्मात्याची वॉरंटी संबंधित निर्मात्याच्या अटींनुसार आहे.', 'दुरुस्ती वॉरंटी असल्यास ती सेवा इनव्हॉइसवर स्वतंत्रपणे नमूद केली जाईल.', 'भौतिक नुकसान, द्रव नुकसान, अनधिकृत दुरुस्ती, गैरवापर किंवा अपघाती नुकसान वॉरंटीमध्ये येऊ शकत नाही.', 'वॉरंटी दाव्यासाठी खरेदीचा किंवा दुरुस्ती सेवेचा वैध पुरावा द्यावा.', 'सर्व वॉरंटी दावे तपासणी आणि लागू अटींच्या अधीन आहेत.']]],
                    ['परतावे आणि रिफंड', [['उत्पादन परतावे आणि रिफंड आमच्या पेमेंट आणि परतावा धोरणानुसार आहेत.', 'पात्र परतावा विनंत्या निश्चित परतावा कालावधीत कराव्या.', 'लागू असल्यास मूळ अॅक्सेसरीज व पॅकेजिंगसह उत्पादने परत करावीत.', 'पूर्ण झालेल्या मोबाईल दुरुस्ती सेवा साधारणतः परत न मिळण्याजोग्या असतात; लागू ग्राहक संरक्षण कायदे याला अपवाद आहेत.', 'मंजूर रिफंड लागू रिफंड प्रक्रियेनुसार केले जातील.']]],
                    ['ग्राहकांच्या जबाबदाऱ्या', [['अचूक आणि पूर्ण माहिती देणे.', 'वेबसाइट व सेवा कायदेशीर उद्देशांसाठी वापरणे.', 'खोट्या ऑर्डर किंवा फसव्या चौकशा टाळणे.', 'मान्य अटींनुसार पेमेंट करणे.', 'दुरुस्ती मागताना अचूक डिव्हाइस माहिती देणे.', 'दुरुस्तीसाठी डिव्हाइस देण्यापूर्वी महत्त्वाच्या वैयक्तिक डेटाचा बॅकअप ठेवणे.', 'आमचे कर्मचारी आणि सेवा प्रतिनिधींशी आदराने वागणे.']]],
                    ['वेबसाइटचा वापर', ['ग्राहकांनी पुढील गोष्टी करू नयेत:', ['आमच्या वेबसाइट किंवा प्रणालींमध्ये अनधिकृत प्रवेश करण्याचा प्रयत्न.', 'हानिकारक सॉफ्टवेअर, व्हायरस किंवा दुर्भावनायुक्त सामग्री वितरित करणे.', 'फसव्या किंवा बेकायदेशीर कामांसाठी वेबसाइट वापरणे.', 'परवानगीशिवाय वेबसाइट मजकूर, ब्रँडिंग, प्रतिमा किंवा साहित्य कॉपी किंवा गैरवापर करणे.', 'वेबसाइटच्या योग्य कार्यात अडथळा आणणे.'], 'या अटींचे उल्लंघन करणाऱ्या वापरकर्त्यांचा प्रवेश मर्यादित करण्याचा अधिकार आम्ही राखून ठेवतो.']],
                    ['बौद्धिक संपदा', ['मजकूर, लोगो, ग्राफिक्स, प्रतिमा, डिझाइन आणि ब्रँडिंगसह सर्व वेबसाइट मजकूर, अन्यथा नमूद नसेल तर, ' . $contact['name'] . ' किंवा संबंधित मालकांचा आहे. पूर्वलिखित परवानगीशिवाय कॉपी, पुनरुत्पादन, वितरण किंवा व्यावसायिक वापर निषिद्ध आहे.']],
                    ['तृतीय-पक्ष सेवा आणि दुवे', ['वेबसाइटवर तृतीय-पक्ष वेबसाइट, पेमेंट गेटवे किंवा बाह्य सेवांचे दुवे असू शकतात. तृतीय-पक्ष प्लॅटफॉर्मचा मजकूर, सुरक्षा, उपलब्धता किंवा गोपनीयता पद्धतींसाठी आम्ही जबाबदार नाही. वापरापूर्वी त्या सेवांच्या अटी व धोरणे तपासावीत.']],
                    ['जबाबदारीची मर्यादा', ['विश्वसनीय उत्पादने आणि सेवा देण्यासाठी आम्ही वाजवी पावले उचलतो. तथापि, लागू कायद्याने परवानगी दिलेल्या मर्यादेपर्यंत, वेबसाइट व्यत्यय, तृतीय-पक्ष सेवा अपयश किंवा आमच्या वाजवी नियंत्रणाबाहेरील परिस्थितींमुळे झालेल्या अप्रत्यक्ष नुकसानीसाठी आम्ही जबाबदार नाही. कायद्याने वगळता न येणारी जबाबदारी या अटींमधून वगळली जात नाही.']],
                    ['गोपनीयता धोरण', ['आम्ही ग्राहकांच्या गोपनीयतेचा आदर करतो आणि गोपनीयता धोरणानुसार वैयक्तिक माहिती हाताळतो. वेबसाइट व सेवा वापरून ग्राहक मान्य करतात की त्यांची माहिती गोपनीयता धोरणात आणि लागू डेटा संरक्षण कायद्यांत वर्णन केल्याप्रमाणे गोळा आणि प्रक्रिया केली जाऊ शकते.']],
                    ['अटी आणि नियमांतील बदल', ['आवश्यकतेनुसार या अटी आणि नियम अद्यतनित किंवा बदलण्याचा अधिकार आम्ही राखून ठेवतो. सुधारित प्रभावी तारखेसह अद्ययावत अटी या पृष्ठावर प्रकाशित केल्या जातील. बदल प्रकाशित झाल्यानंतरचा सतत वापर लागू कायद्याने परवानगी दिलेल्या मर्यादेपर्यंत अद्ययावत अटींच्या अधीन असेल.']],
                    ['लागू कायदा आणि अधिकारक्षेत्र', ['या अटी आणि नियम भारताच्या कायद्यांद्वारे नियंत्रित केले जातील. वेबसाइट, उत्पादने किंवा सेवांच्या वापरातून निर्माण होणारे कोणतेही वाद लागू कायद्यानुसार महाराष्ट्रातील लागू ठिकाणच्या सक्षम न्यायालयांच्या अधिकारक्षेत्रात येतील.']],
                ],
            ],
        ],
    ];
}
