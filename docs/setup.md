# Headless Shop checkout

Use the reviewed Shop 1.x development source until a Shop release includes hosted checkout and promotions. Install Core and Shop before Shop API. Shop API supplies its own purchase routes. The separate published-pages API depends on Layout Builder and Admin, so it is unnecessary for this headless checkout. This surface accepts Sanctum personal access tokens with the explicit `shop:checkout` ability. Give the token to the trusted integration and keep it in server-side secret storage.

Define a profile under `capell-shop-api.profiles` in trusted host configuration. Set `token_ids` to the allowed Sanctum token IDs and provide `store_id`, `site_id`, `channel`, `market_id`, `currency`, `price_list_id` and `stock_location_id`. Use a Shop-linked Site and an active Shop Channel, Market, price list and stock location. A product offered through this profile can exist without a CMS page. Changing scope requires starting a new cart.

Send `Authorization: Bearer <token>` with all requests. [Tokens, profiles and errors](tokens-and-checkout.md) shows how to issue the token, bind it to a profile, and handle rate limits and error codes. Add a stable `Idempotency-Key` on cart creation and order placement, and reuse that key when retrying the same request.

| Method | Path relative to `/api/v1/shop/{profile}` | Input and result                                                                                                                                              |
| ------ | ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `offers?sku={sku}`                        | Returns an exact offer while the profile’s location has stock. Checkout reserves stock after the buyer accepts the quote.                                     |
| POST   | `carts`                                   | Returns an opaque cart handle.                                                                                                                                |
| GET    | `carts/{cart}`                            | Returns the active cart version and expiry.                                                                                                                   |
| PUT    | `carts/{cart}/lines`                      | Accepts SKU, integer quantity and cart version. Zero removes the line.                                                                                        |
| POST   | `carts/{cart}/checkout`                   | Accepts cart version and an address when the fulfilment policy requires it. Returns the checkout handle, subtotal, discount, shipping, tax, total and expiry. |
| POST   | `carts/{cart}/orders`                     | Accepts the checkout handle and returns its order reference.                                                                                                  |
| GET    | `carts/{cart}/orders/{reference}`         | Returns current order status, accepted totals and available hosted payment methods.                                                                           |
| POST   | `carts/{cart}/orders/{reference}/payment` | Accepts a listed method key and returns its approved HTTPS payment URL.                                                                                       |

Line updates check catalogue eligibility and the cart version. Shop reserves stock when the buyer places the accepted order. If Shop cannot reserve enough stock, order placement returns `409` with `checkout_changed`. A conflict response means the current cart, offer or checkout needs review. Refresh the cart or quote before asking the buyer to place a replacement order. Payment confirmation, refunds and fulfilment use Shop’s trusted operator workflows. All buyer responses use a private cache policy and omit internal cart credentials.

Use the accepted `discount_minor` as a positive reduction to the subtotal. It remains on the order after a promotion changes or ends.
