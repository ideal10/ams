import CurrencyUnitController from './CurrencyUnitController'
import CurrencyUnitValueController from './CurrencyUnitValueController'
import InterestRateController from './InterestRateController'
import PropertyController from './PropertyController'
import PropertyTax from './PropertyTax'
import PropertyTypeController from './PropertyTypeController'

const Treasury = {
    CurrencyUnitController: Object.assign(CurrencyUnitController, CurrencyUnitController),
    CurrencyUnitValueController: Object.assign(CurrencyUnitValueController, CurrencyUnitValueController),
    InterestRateController: Object.assign(InterestRateController, InterestRateController),
    PropertyController: Object.assign(PropertyController, PropertyController),
    PropertyTax: Object.assign(PropertyTax, PropertyTax),
    PropertyTypeController: Object.assign(PropertyTypeController, PropertyTypeController),
}

export default Treasury