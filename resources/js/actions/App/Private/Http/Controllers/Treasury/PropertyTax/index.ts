import AssessmentController from './AssessmentController'
import AccountStatementController from './AccountStatementController'
import InterestDiscountController from './InterestDiscountController'
import StatuteController from './StatuteController'
import RateSettingController from './RateSettingController'
import IncentiveDiscountController from './IncentiveDiscountController'

const PropertyTax = {
    AssessmentController: Object.assign(AssessmentController, AssessmentController),
    AccountStatementController: Object.assign(AccountStatementController, AccountStatementController),
    InterestDiscountController: Object.assign(InterestDiscountController, InterestDiscountController),
    StatuteController: Object.assign(StatuteController, StatuteController),
    RateSettingController: Object.assign(RateSettingController, RateSettingController),
    IncentiveDiscountController: Object.assign(IncentiveDiscountController, IncentiveDiscountController),
}

export default PropertyTax