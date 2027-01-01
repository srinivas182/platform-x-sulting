# Connect another system

For the developer of the other system. The formal description is at `https://www.example.com/api/v1/openapi.json`. Most tools can load it.

## Start

1. An administrator makes a key in HQ, under Outside systems, and chooses what it may do.
2. Keep the key on your server. Never put it in a web page or an app.
3. Ask who you are:

```
curl https://www.example.com/api/v1 -H "Authorization: Bearer YOUR_KEY"
```

## What you can do

| Request | Right | What it gives |
|---|---|---|
| `GET /api/v1/leads` | `leads.read` | Leads. Filter with `stage` |
| `GET /api/v1/leads/L-ABC123` | `leads.read` | One lead |
| `POST /api/v1/leads` | `leads.write` | Adds a lead |
| `GET /api/v1/people` | `clients.read` | People and their permissions for marketing |
| `GET /api/v1/companies` | `clients.read` | Companies |
| `GET /api/v1/invoices` | `invoices.read` | Invoices that were sent |
| `GET /api/v1/invoices/INV-00001` | `invoices.read` | One invoice |

Names, email addresses and phone numbers show only when the key also has `clients.read`. Amounts are in whole cents. Times are in UTC.

## Keep up to date

Lists come oldest change first. Ask for `?changed_since=2027-02-01T08:00:00Z&limit=100`. When `next_cursor` is not empty, send it back as `cursor` to get the next page. Remember the last `updated_at` for next time. A record can come twice, so match it by its reference, number or id.

## Add a lead

```
curl https://www.example.com/api/v1/leads \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Idempotency-Key: your-own-number-123" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Nomsa Example",
    "email": "nomsa@example.org",
    "message": "We lose money on fixed prices.",
    "service": "S01",
    "source": "Trade fair"
  }'
```

- Send your own `Idempotency-Key`. If the line drops, send the same request again within a day. You get the same lead, and no second one.
- Someone who already has an open lead for the same need keeps that lead. The answer is then 200, and 201 for a new lead.
- Set `may_email_marketing` to true only if the person agreed, and send the exact words in `permission_text`.
- Someone who asked us to delete them cannot be added this way.

## Hear when something happens

An administrator adds your https address in HQ and gives you the secret. We follow the open [Standard Webhooks](https://www.standardwebhooks.com) rules, so their ready libraries can check our messages.

```
{
  "type": "payment.received",
  "timestamp": "2027-02-01T08:00:00Z",
  "data": {"payment": "INV-00001-AB12", "invoice": "INV-00001"}
}
```

| Type | When |
|---|---|
| `lead.created` | A new lead |
| `lead.moved` | A lead moves to another stage |
| `proposal.signed` | A client signs a proposal |
| `invoice.sent` | An invoice is sent |
| `payment.received` | A payment arrives |
| `person.deleted` | Delete your copy of this person. The law may ask it of you too |

- Messages hold references only. Read the details with your key.
- Check `webhook-signature` before you trust a message. Refuse one that is older than five minutes.
- Answer with a 2xx code within 15 seconds, and do the work after.
- The same message can come twice. `webhook-id` stays the same.
- If you do not answer, we try six more times over about 35 hours. Then we stop and tell the administrator.

## When something is wrong

```
{
  "error": {
    "code": "not_valid",
    "message": "Some details are missing or wrong.",
    "fields": {"email": ["The email field is required."]}
  }
}
```

| Code | Meaning |
|---|---|
| 401 | The key is wrong or has ended |
| 403 | The key may not do this |
| 404 | It does not exist |
| 409 | The `Idempotency-Key` was used with other details |
| 422 | Details are missing or wrong |
| 429 | More than 120 requests in a minute. Wait for the seconds in `Retry-After` |
| 5xx | Our problem. Try again later |

## Our promise

We may add fields and event types to version 1, so ignore what you do not know. We do not rename or remove anything in it. A change that breaks you goes into version 2, and version 1 keeps working beside it.
