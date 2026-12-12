# Generic OpenAI API provider for Moodle

[![GitHub Release](https://img.shields.io/github/release/marcusgreen/moodle-aiprovider_genericopenai.svg)](https://github.com/marcusgreen/moodle-aiprovider_genericopenai/releases)
[![Moodle Support](https://img.shields.io/badge/Moodle-%3E%3D%205.2-blue)](https://github.com/marcusgreen/moodle-aiprovider_genericopenai)

An AI provider for the Moodle AI subsystem that works with any server offering the OpenAI API, such as OpenAI,
Groq, Ollama, vLLM, LM Studio, OpenRouter and Together AI. It supports the generate text, summarise text,
explain text and generate image actions.

## Connection test and model list

No model names are built in, as the models a service offers change over time. The AI model lists are taken from
the server's own list of models, which is refreshed every hour, so new models appear without a plugin update.
Listing models uses no tokens, so the refresh does not add to token costs.
A Test connection button checks the endpoint and API key without using any tokens, and warns about actions whose
model the server does not list.

![Provider instance settings for Groq, after Test connection and get models reports that the server lists 12 models](docs/images/connectiontest.png)

Models can optionally be described in JSON, typed in or loaded from a file, to give them display names, a default,
settings fields or image sizes. Extra request parameters such as temperature can be set for any model.

## Per-request model and system instruction

Unlike the AI providers that ship with Moodle, this provider lets another plugin choose the model for a
request, so one instance can serve several models, such as a grading model and a safety classifier on the
same Ollama server. For text actions it can also replace the administrator's system instruction or send none.
Both are off by default, must be allowed in the provider instance settings, and apply only to the request
they are set on. See [Model override](docs/userdocs.md#model-override) and
[System instruction override](docs/userdocs.md#system-instruction-override).

## Content screening

Optionally, each text response can be checked by a small guard model, such as `granite3-guardian` or
`llama-guard3`, for content that should not be present, such as personal information. Screening runs in a
background task after the user has the response, so it adds no delay, and flagged responses are logged
for administrators to review. The guard can run on a separate, local endpoint. See
[Content screening](docs/userdocs.md#content-screening).

## About

Full user documentation is in [docs/userdocs.md](docs/userdocs.md)

This plugin was written by Marcus Green

The latest source can be found at

https://github.com/marcusgreen/moodle-aiprovider_genericopenai

## Requirements

Moodle 5.2 or later, which needs PHP 8.3 or later.

## Installation

Place the files in a directory

moodle/public/ai/provider/genericopenai

Where moodle is the directory containing your Moodle code. Since Moodle 5.1 the web root is its public directory.

Go to Site Administration/Notifications

Then go to Site Administration/General/AI/AI providers, create a new provider instance and choose
Generic OpenAI API provider. Enter the API endpoint, for example https://api.openai.com/v1,
https://api.groq.com/openai/v1 or http://localhost:11434/v1 for Ollama, and the API key.

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).
