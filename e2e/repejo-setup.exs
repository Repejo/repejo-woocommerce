# Creates, or finds, what the e2e suite needs in a local Repejo dev server:
# the API token, a one-time :api checkout with the address lookup on and a
# webhook endpoint to the shop.
# Run from the Repejo worktree:
#
#   task run-script-attached -- /path/to/e2e/repejo-setup.exs <staff email>
#
# Prints one line starting with E2E_JSON= that e2e/setup.sh reads.

alias Repejo.CustomerRepo
alias Repejo.CustomerRepo.RepoManager
alias Repejo.Payers.Checkout
alias Repejo.Webhooks
alias Repejo.Webhooks.WebhookEndpoint
alias RepejoWeb.Organisations.Schema.Organisation
alias RepejoWeb.ShortLinks.Schema.ShortLink
alias RepejoWeb.Stripe.Schema.StripeSettings
alias RepejoWeb.Swish.Schema.SwishOnetimeNumber

import Ecto.Query

slug = "e2ewc"
webhook_url = "http://localhost:8081/wp-json/repejo/v1/webhook"

events = ~w(
  payment_session.succeeded
  payment_session.awaiting_payment
  payment_session.cancelled
  payment_session.expired
  receivable.created
  receivable.updated
  receivable.deleted
  transaction.created
)

# Opening the merchant simulator once runs its seeds (e2e/setup.sh does),
# which give the seeded staff user's org the API token, the Stripe settings
# and the Swish number the checkout below uses.
[email] = System.argv()

%Repejo.Account.User{organisations: [org | _]} =
  Repejo.Account.User
  |> Repejo.Repo.get_by!(email: email)
  |> Repejo.Repo.preload(:organisations)

RepoManager.set_tenant(org.id)

stripe = CustomerRepo.one!(from s in StripeSettings, limit: 1)
swish = CustomerRepo.one!(from s in SwishOnetimeNumber, limit: 1)

attrs = %{
  "name" => "E2E WooCommerce",
  "product_type" => "api",
  "reference" => "E2EWOO",
  "donor_audience" => "both",
  "invoice_enabled" => true,
  "stripe_settings_id" => stripe.id,
  "stripe_card_enabled" => true,
  "stripe_apple_pay_enabled" => true,
  "stripe_google_pay_enabled" => true,
  "swish_onetime_number_id" => swish.id,
  "minimum_amount_onetime" => 10,
  "payment_period_template" => %{"time_period" => "onetime"},
  "country" => org.country
}

# The plugin's "Hämta adress" asks Repejo, which answers only for an :api
# checkout with the address lookup on. In dev, NuSvar is Nusvar.MockClient.
# The checkout page offers the fee cover and an extra gift of 25, 50 or 75 kr.
branding_attrs = %{
  "personal_identity_number_fetch_address" => true,
  "cover_transaction_cost" => true,
  "cover_transaction_cost_pre_checked" => false,
  "extra_gift_enabled" => true,
  "extra_gift_label" => %{"sv" => "Extra gåva"},
  "predefined_amounts" => [25, 50, 75]
}

# The checkout's branding starts from the organisation default on every run,
# as a checkout created in the back office does: it carries the colours.
branding =
  Organisation.branding_default(org.name)
  |> Shared.struct_to_map_recursive()
  |> Map.new(fn {key, value} -> {to_string(key), value} end)
  |> Map.merge(branding_attrs)

checkout =
  case CustomerRepo.get_by(Checkout, slug: slug) do
    %Checkout{} = checkout ->
      checkout
      |> Checkout.changeset(Map.put(attrs, "branding", branding))
      |> CustomerRepo.update!()

    nil ->
      %Checkout{}
      |> Checkout.changeset(Map.merge(attrs, %{"slug" => slug, "branding" => branding}))
      |> CustomerRepo.insert!()
  end

case Repejo.Repo.get_by(ShortLink, slug: slug) do
  %ShortLink{} ->
    :ok

  nil ->
    %ShortLink{}
    |> ShortLink.changeset(%{slug: slug, organisation_id: org.id})
    |> Repejo.Repo.insert!()
end

endpoint =
  case CustomerRepo.get_by(WebhookEndpoint, url: webhook_url) do
    %WebhookEndpoint{subscribed_events: subscribed, active: true} = endpoint
    when subscribed == events ->
      endpoint

    %WebhookEndpoint{} = endpoint ->
      {:ok, endpoint} =
        Webhooks.update_webhook_endpoint(endpoint, %{subscribed_events: events, active: true})

      endpoint

    nil ->
      {:ok, endpoint} =
        Webhooks.create_webhook_endpoint(%{
          url: webhook_url,
          description: "E2E WooCommerce",
          active: true,
          subscribed_events: events
        })

      endpoint
  end

IO.puts(
  "E2E_JSON=" <>
    Jason.encode!(%{
      tenant: org.id,
      checkout_id: checkout.id,
      short_code: slug,
      api_token: Repejo.MerchantSim.Seeds.bearer_token(),
      webhook_secret: endpoint.secret_key
    })
)
