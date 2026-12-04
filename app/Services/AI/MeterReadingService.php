<?php

namespace App\Services\AI;

/**
 * Reads the KG and amount from a photo of a gas dispenser display, using
 * whichever AI provider/model an admin picked for the "meter_reading" action.
 */
class MeterReadingService
{
    public const PROMPT = "You are an OCR model. Your task is to read an image of a gas machine display and extract two numeric values from the brightest part of the image. The top number is the KG (kilograms). The bottom number is the Amount (money).

                                Rules for KG (top number):
                                - It always has exactly two digits after a decimal point. For example: 18584.27.
                                - If the decimal point is faint or missing, infer its correct position so the value ends with exactly two decimal digits (e.g. 1858427 -> 18584.27).

                                Rules for Amount (bottom number):
                                - Read it exactly as displayed. Do NOT force or invent decimal places.
                                - Many machines show the amount as a whole number (no decimal), e.g. 218885.
                                - Some machines show it with two decimal digits, e.g. 218885.22.
                                - Only include a decimal point if one is clearly visible on the display. Otherwise return the amount as a plain integer (no decimal point, no trailing zeros).
                                - Do not pad with .00 and do not strip a real decimal that is shown.

                                Be very careful not to confuse similar-looking digits. Most importantly:

                                Do not confuse 8 with 0

                                Do not confuse 6 with 5

                                Do not confuse 1 with 7

                                If any digit is unclear or partially hidden, use the overall shape and spacing to identify the correct number.

                                You must return the result in this exact format, as a JSON array of two raw numbers (not strings): [KG, AMOUNT]
                                Examples of valid output:
                                [18584.27, 218885.22]
                                [18584.27, 218885]

                                Do not add any quotes, extra text, newlines, or symbols. Only return the two numbers inside square brackets, separated by a comma.

                                If the image is invalid or does not contain two valid numeric values in the bright section, return: null

                                Return only the array or null — nothing else.";

    public function __construct(protected AIManager $ai) {}

    /**
     * Returns the model's raw reply, e.g. "[18584.27, 218885]" or "null".
     *
     * @throws \RuntimeException when the AI request fails.
     */
    public function analyzeImage(string $imagePath): string
    {
        $text = trim($this->ai->run('meter_reading', self::PROMPT, $imagePath));

        // Some models wrap the answer in a markdown code fence.
        $text = preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $text);

        return trim($text);
    }
}
